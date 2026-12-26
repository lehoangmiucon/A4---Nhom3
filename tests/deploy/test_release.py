"""Release safety tests; uses temporary fixtures, never a real hosting/database."""

import json
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name) / "source"
        self.root.mkdir()

    def write(self, path, value="fixture"):
        target = self.root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(value, encoding="utf-8")

    def build(self):
        output = Path(self.temp.name) / "release.tar.gz"
        process = subprocess.run(
            [sys.executable, str(ROOT / "scripts/deploy/build-release.py"),
             "--source", str(self.root), "--output", str(output),
             "--revision", "a" * 40], capture_output=True, text=True,
        )
        return process, output

    def fixture(self):
        for path in ["artisan", "composer.json", "composer.lock", "vendor/autoload.php",
                     "bootstrap/app.php", "public/index.php", "public/.htaccess",
                     "app/Models/User.php", "config/app.php", "routes/web.php",
                     "database/migrations/one.php", "lang/vi/auth.php",
                     "resources/views/home.blade.php"]:
            self.write(path)

    def test_release_contains_runtime_but_no_secrets_uploads_database_or_machine_cache(self):
        self.fixture()
        for path in [".env", "auth.json", "storage/app/private/backup.sql",
                     "storage/app/public/photo.jpg", "public/storage/photo.jpg",
                     "database/database.sqlite", "database/dump.sql", "database/backup.sql.gz",
                     "bootstrap/cache/config.php", "bootstrap/cache/routes-v7.php",
                     "public/hot", "public/error_log", "public/.env", "public/uploads/student.jpg",
                     "public/upload/old.jpg", "public/avatars/person.jpg",
                     "public/attachments/evidence.jpg", "tests/secret.txt",
                     "docs/private.txt", ".git/config"]:
            self.write(path, "must not ship")
        process, output = self.build()
        self.assertEqual(process.returncode, 0, process.stderr)
        with tarfile.open(output) as archive:
            names = set(archive.getnames())
            self.assertIn("app/Models/User.php", names)
            self.assertIn("database/migrations/one.php", names)
            self.assertIn("public/.htaccess", names)
            self.assertNotIn("storage/app/public/photo.jpg", names)
            self.assertNotIn("public/storage/photo.jpg", names)
            self.assertNotIn("public/uploads/student.jpg", names)
            self.assertNotIn("public/upload/old.jpg", names)
            self.assertNotIn("public/avatars/person.jpg", names)
            self.assertNotIn("public/attachments/evidence.jpg", names)
            self.assertNotIn("public/.env", names)
            self.assertFalse(any(name.startswith("bootstrap/cache/") for name in names))
            self.assertFalse(any("must not ship" in archive.extractfile(name).read().decode("utf-8")
                                 for name in names if archive.getmember(name).isfile()))
            metadata = json.load(archive.extractfile("public/deployment.json"))
            self.assertEqual(metadata["revision"], "a" * 40)

    def test_missing_dependencies_fail_without_publishing_archive(self):
        self.fixture()
        (self.root / "vendor/autoload.php").unlink()
        process, output = self.build()
        self.assertNotEqual(process.returncode, 0)
        self.assertFalse(output.exists())

    def test_no_dev_dependencies_allowed_in_production_archive(self):
        self.fixture()
        self.write("vendor/phpunit/phpunit/phpunit")
        process, output = self.build()
        self.assertNotEqual(process.returncode, 0)
        self.assertFalse(output.exists())

    @unittest.skipIf(sys.platform == "win32", "symlink permission differs on Windows")
    def test_link_to_private_material_is_never_followed(self):
        self.fixture()
        outside = Path(self.temp.name) / "secret.txt"
        outside.write_text("secret", encoding="utf-8")
        (self.root / "public/leak.txt").symlink_to(outside)
        process, output = self.build()
        self.assertNotEqual(process.returncode, 0)
        self.assertFalse(output.exists())


if __name__ == "__main__":
    unittest.main()
