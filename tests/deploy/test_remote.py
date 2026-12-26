"""Exercise deployment ordering/failures on a disposable Linux filesystem.

PHP, MySQL and HTTP are fakes. No server, production database or provider is used.
"""

import hashlib
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest


SCRIPT = Path(__file__).resolve().parents[2] / "scripts/deploy/remote.sh"
REVISION = "a" * 40
RELEASE_ID = REVISION + "-123-1"


@unittest.skipIf(sys.platform == "win32", "requires Linux symlink/flock semantics; runs on GitHub Ubuntu")
class RemoteDeploymentTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="helpdesk-deploy-test-")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        for path in ["shared/storage/framework", "shared/storage/app/public", "incoming", "releases/old", "bin"]:
            (self.root / path).mkdir(parents=True)
        (self.root / ".helpdesk-deploy-root").touch()
        (self.root / "shared/.env").write_text("fixture-environment")
        (self.root / "shared/.env").chmod(0o600)
        (self.root / "shared/storage/app/public/evidence.jpg").write_text("keep-evidence")
        (self.root / "releases/old/artisan").touch()
        (self.root / "current").symlink_to(self.root / "releases/old", target_is_directory=True)
        self.log = self.root / "operations.log"
        self.program("php", '''
import json, os, pathlib, sys
root = pathlib.Path(os.environ['TEST_DEPLOY_ROOT'])
args = sys.argv[1:]
if args[0] == '-r':
    try:
        metadata = json.load(sys.stdin)
    except ValueError:
        sys.exit(1)
    sys.exit(0 if metadata.get('revision') == args[-2] and metadata.get('release') == args[-1] else 1)
if args[0].endswith('/artisan') or args[0] == 'artisan':
    stage = args[1]
elif args[0].endswith('preflight.php'):
    stage = 'preflight'
elif args[0].endswith('backup-database.php'):
    stage = 'backup'
else:
    sys.exit(2)
with (root/'operations.log').open('a') as log:
    log.write(stage + '\\n')
if os.environ.get('FAIL_STAGE') == stage:
    sys.exit(1)
if stage == 'backup':
    pathlib.Path(args[1]).write_text('fixture SQL backup')
elif stage == 'down':
    (root/'shared/storage/framework/down').touch()
elif stage == 'up':
    (root/'shared/storage/framework/down').unlink(missing_ok=True)
''')
        self.program("mysqldump", "pass\n")
        self.program("sleep", "pass\n")
        self.program("curl", '''
import json, os, sys
if os.environ.get('FAIL_STAGE') == 'health':
    sys.exit(22)
if '/up/deployment' in sys.argv[-1]:
    release = os.environ['TEST_RELEASE']
    if os.environ.get('FAIL_STAGE') == 'stale-runtime':
        release = 'old-running-app'
    print(json.dumps({'revision': os.environ['TEST_REVISION'], 'release': release}))
''')
        archive = self.root / "incoming" / (RELEASE_ID + ".tar.gz")
        with tarfile.open(archive, "w:gz") as tar:
            for name in ["artisan", "vendor/autoload.php", "public/index.php",
                         "scripts/deploy/preflight.php", "scripts/deploy/backup-database.php"]:
                data = b"fixture"
                info = tarfile.TarInfo(name)
                info.mode = 0o644
                info.size = len(data)
                tar.addfile(info, io.BytesIO(data))
        self.checksum = hashlib.sha256(archive.read_bytes()).hexdigest()

    def program(self, name, source):
        target = self.root / "bin" / name
        target.write_text("#!/usr/bin/env python3\n" + source)
        target.chmod(0o755)

    def deploy(self, failure="", public_path=None):
        environment = dict(os.environ, PATH=str(self.root / "bin") + os.pathsep + os.environ["PATH"],
                           TEST_DEPLOY_ROOT=str(self.root), FAIL_STAGE=failure, TEST_REVISION=REVISION,
                           TEST_RELEASE=RELEASE_ID)
        command = ["bash", str(SCRIPT), str(self.root), RELEASE_ID, self.checksum,
                   "https://fixture.invalid", str(self.root / "bin/php"), "mysqldump", REVISION]
        if public_path is not None:
            command.append(str(public_path))
        process = subprocess.run(command,
            capture_output=True, text=True, env=environment, timeout=20,
        )
        operations = self.log.read_text().splitlines() if self.log.exists() else []
        return process, operations

    def test_success_backs_up_before_migrating_and_preserves_environment_and_uploads(self):
        process, operations = self.deploy()
        self.assertEqual(process.returncode, 0, process.stderr)
        self.assertLess(operations.index("backup"), operations.index("migrate"))
        self.assertEqual((self.root / "current").resolve(), self.root / "releases" / RELEASE_ID)
        self.assertEqual((self.root / "current/.env").read_text(), "fixture-environment")
        self.assertEqual((self.root / "current/storage/app/public/evidence.jpg").read_text(), "keep-evidence")
        self.assertFalse((self.root / "shared/storage/framework/down").exists())
        self.assertTrue((self.root / "backups" / (RELEASE_ID + ".sql")).exists())

    def test_cpanel_first_activation_preserves_public_baseline_and_live_storage(self):
        live = self.root.parent / (self.root.name + "-site")
        live.mkdir()
        self.addCleanup(lambda: live.rmdir())
        public = live / "public"
        public.mkdir()
        (public / "legacy.css").write_text('legacy')
        process, operations = self.deploy(public_path=public)
        self.addCleanup(lambda: public.unlink() if public.is_symlink() else None)
        self.assertEqual(process.returncode, 0, process.stderr)
        self.assertTrue(public.is_symlink())
        self.assertEqual((self.root / "backups" / ("public-before-" + RELEASE_ID) / "legacy.css").read_text(), 'legacy')
        self.assertEqual((self.root / "shared/storage/app/public/evidence.jpg").read_text(), 'keep-evidence')

    def test_stale_php_runtime_cannot_pass_using_new_static_assets(self):
        process, operations = self.deploy('stale-runtime')
        self.assertNotEqual(process.returncode, 0)
        self.assertEqual(operations[-1], 'down')

    def test_preflight_failure_does_not_enter_maintenance_or_change_current(self):
        process, operations = self.deploy("preflight")
        self.assertNotEqual(process.returncode, 0)
        self.assertEqual(operations, ["preflight"])
        self.assertEqual((self.root / "current").resolve(), self.root / "releases/old")
        self.assertFalse((self.root / "shared/storage/framework/down").exists())

    def test_code_is_readable_by_web_server_and_environment_remains_private(self):
        process, operations = self.deploy()
        self.assertEqual(process.returncode, 0, process.stderr)
        current = self.root / "current"
        self.assertEqual((current / "public/index.php").stat().st_mode & 0o444, 0o444)
        self.assertEqual(current.stat().st_mode & 0o111, 0o111)
        self.assertEqual((current / "public").stat().st_mode & 0o111, 0o111)
        self.assertEqual((self.root / "shared/.env").stat().st_mode & 0o777, 0o600)

    def test_backup_failure_does_not_migrate_and_restores_previous_availability(self):
        process, operations = self.deploy("backup")
        self.assertNotEqual(process.returncode, 0)
        self.assertNotIn("migrate", operations)
        self.assertEqual((self.root / "current").resolve(), self.root / "releases/old")
        self.assertEqual(operations[-1], "up")
        self.assertFalse((self.root / "shared/storage/framework/down").exists())

    def test_partial_migration_keeps_maintenance_and_does_not_switch_code(self):
        process, operations = self.deploy("migrate")
        self.assertNotEqual(process.returncode, 0)
        self.assertNotIn("up", operations)
        self.assertEqual((self.root / "current").resolve(), self.root / "releases/old")
        self.assertTrue((self.root / "shared/storage/framework/down").exists())
        self.assertTrue((self.root / "backups" / (RELEASE_ID + ".sql")).exists())

    def test_failed_http_smoke_keeps_backup_and_returns_to_maintenance(self):
        process, operations = self.deploy("health")
        self.assertNotEqual(process.returncode, 0)
        self.assertEqual(operations[-1], "down")
        self.assertTrue((self.root / "shared/storage/framework/down").exists())
        self.assertTrue((self.root / "backups" / (RELEASE_ID + ".sql")).exists())


if __name__ == "__main__":
    unittest.main()
