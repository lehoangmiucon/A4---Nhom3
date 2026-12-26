"""Publishing/confirmation use fake GitHub and HTTP; no releases are published."""

import importlib.util
import io
import json
from pathlib import Path
import tarfile
import tempfile
import unittest


spec = importlib.util.spec_from_file_location(
    "publish", Path(__file__).resolve().parents[2] / "scripts/deploy/publish-release.py"
)
publish = importlib.util.module_from_spec(spec)
spec.loader.exec_module(publish)


class PublishTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.archive = Path(self.temp.name) / "helpdesk.tar.gz"
        self.revision = "a" * 40
        self.release = self.revision + "-123-1"
        self.environment = {
            "GITHUB_REPOSITORY": "team/helpdesk", "GITHUB_SHA": self.revision,
            "GITHUB_RUN_ID": "123", "GITHUB_RUN_ATTEMPT": "1", "GH_TOKEN": "fake-test-token",
            "DEPLOY_URL": "https://helpdesk.example.test", "DEPLOY_WAIT_SECONDS": "30",
        }
        with tarfile.open(self.archive, "w:gz") as tar:
            body = json.dumps({"revision": self.revision, "release": self.release}).encode()
            info = tarfile.TarInfo("public/deployment.json")
            info.size = len(body)
            tar.addfile(info, io.BytesIO(body))

    def test_assets_complete_before_draft_is_published(self):
        calls = []

        def request(method, url, body, content_type, token):
            calls.append((method, url, body))
            if method == "POST" and url.endswith("/releases"):
                self.assertTrue(body["draft"])
                return {"id": 7}
            if "name=helpdesk.tar.gz" in url:
                return {"id": 8}
            if "name=manifest.json" in url:
                metadata = json.loads(body)
                self.assertEqual(metadata["release"], self.release)
                return {"id": 9}
            return {}

        result = publish.publish_release(self.environment, self.archive, request)
        self.assertEqual(result["release"], self.release)
        self.assertEqual(calls[-1][0], "PATCH")
        self.assertEqual(calls[-1][2], {"draft": False})

    def test_failed_asset_upload_never_publishes_draft(self):
        calls = []

        def request(method, url, body, content_type, token):
            calls.append(method)
            if url.endswith("/releases"):
                return {"id": 7}
            raise RuntimeError("simulated upload failure")

        with self.assertRaises(RuntimeError):
            publish.publish_release(self.environment, self.archive, request)
        self.assertNotIn("PATCH", calls)

    def test_wrong_release_identity_is_rejected_before_github(self):
        self.environment["GITHUB_RUN_ATTEMPT"] = "2"
        with self.assertRaises(ValueError):
            publish.publish_release(self.environment, self.archive, lambda *args: self.fail("Must not contact GitHub"))

    def test_health_check_requires_run_id_not_only_same_commit(self):
        tick = [0]

        def sleep(seconds):
            tick[0] += seconds

        def get(url):
            if "/up/deployment" in url:
                return json.dumps({"revision": self.revision, "release": self.revision + "-122-1"}).encode()
            return b"ok"

        with self.assertRaises(TimeoutError):
            publish.wait_for_deployment(self.environment, get, sleep, lambda: tick[0])

    def test_matching_run_and_health_confirms_deployment(self):
        def get(url):
            return (json.dumps({"revision": self.revision, "release": self.release}).encode()
                    if "/up/deployment" in url else b"ok")

        publish.wait_for_deployment(self.environment, get, lambda *args: self.fail("No wait needed"))


if __name__ == "__main__":
    unittest.main()
