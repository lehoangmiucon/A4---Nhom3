"""Reject incomplete or unsafe deployment settings before opening SSH."""

import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch


spec = importlib.util.spec_from_file_location(
    "transport", Path(__file__).resolve().parents[2] / "scripts/deploy/upload-and-deploy.py"
)
transport = importlib.util.module_from_spec(spec)
spec.loader.exec_module(transport)


class TransportTests(unittest.TestCase):
    def environment(self):
        return {
            "DEPLOY_HOST": "hosting.example.test", "DEPLOY_USER": "deployer",
            "DEPLOY_SSH_KEY": "test-private-key-placeholder",
            "DEPLOY_KNOWN_HOSTS": "test-host-key-placeholder",
            "DEPLOY_ROOT": "/home/team/helpdesk-deploy",
            "DEPLOY_URL": "https://helpdesk.example.test",
            "DEPLOY_REVISION": "a" * 40, "DEPLOY_RUN": "123-1",
        }

    def test_missing_settings_never_contact_a_server(self):
        with patch.object(transport.subprocess, "run") as run:
            with self.assertRaises(ValueError):
                transport.deploy({})
            run.assert_not_called()

    def test_unsafe_paths_hosts_executable_and_urls_are_rejected(self):
        for key, value in [
            ("ROOT", "/"), ("ROOT", "/home"), ("ROOT", "/home/../other"),
            ("ROOT", "/home/team/app;echo bad"), ("HOST", "-oProxyCommand=bad"),
            ("USER", "someone@other"), ("PORT", "0"), ("PORT", "70000"),
            ("PHP", "php;bad"), ("URL", "http://insecure.example.test"),
            ("URL", "https://user:password@example.test"),
            ("REVISION", "main"), ("RUN", "$(bad)"),
        ]:
            with self.subTest(key=key, value=value):
                environment = self.environment()
                environment["DEPLOY_" + key] = value
                with patch.object(transport.subprocess, "run") as run:
                    with self.assertRaises(ValueError):
                        transport.deploy(environment)
                    run.assert_not_called()

    def test_custom_hosting_php_path_and_ssh_port_are_supported(self):
        environment = self.environment()
        environment.update(DEPLOY_PORT="2222", DEPLOY_PHP="/opt/alt/php82/usr/bin/php")
        result = transport.settings(environment)
        self.assertEqual(result["PHP"], "/opt/alt/php82/usr/bin/php")
        self.assertEqual(result["PORT"], "2222")


if __name__ == "__main__":
    unittest.main()
