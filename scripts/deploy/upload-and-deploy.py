#!/usr/bin/env python3
"""SSH transport. Secrets stay in temporary files; host keys must be pre-verified."""

import hashlib
import os
from pathlib import Path
import re
import shlex
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit


def settings(environment):
    required = ("HOST", "USER", "SSH_KEY", "KNOWN_HOSTS", "ROOT", "URL", "REVISION", "RUN")
    values = {name: environment.get("DEPLOY_" + name, "").strip() for name in required}
    if any(not value for value in values.values()):
        raise ValueError("Missing deployment settings. See docs/ci-cd.md; production was not contacted.")
    if not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9.-]*", values["HOST"]):
        raise ValueError("Invalid SSH host.")
    if not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_-]*", values["USER"]):
        raise ValueError("Invalid SSH user.")
    if not re.fullmatch(r"/[A-Za-z0-9_./-]+", values["ROOT"]) or ".." in values["ROOT"].split("/"):
        raise ValueError("Deploy root must be an absolute path without spaces or traversal.")
    values["ROOT"] = values["ROOT"].rstrip("/")
    if values["ROOT"] in {"", "/home", "/var", "/var/www", "/tmp"}:
        raise ValueError("Deploy root must be a dedicated application directory.")
    parsed = urlsplit(values["URL"])
    if parsed.scheme != "https" or not parsed.hostname or parsed.username or parsed.password or parsed.query or parsed.fragment:
        raise ValueError("Deployment URL must be an HTTPS application base URL.")
    values["URL"] = values["URL"].rstrip("/")
    if not re.fullmatch(r"[a-f0-9]{40}", values["REVISION"]):
        raise ValueError("Invalid deployment revision.")
    if not re.fullmatch(r"[0-9]+-[0-9]+", values["RUN"]):
        raise ValueError("Invalid deployment run.")
    values["PORT"] = environment.get("DEPLOY_PORT", "22")
    if not values["PORT"].isdigit() or not 1 <= int(values["PORT"]) <= 65535:
        raise ValueError("Invalid SSH port.")
    for name, default in (("PHP", "php"), ("MYSQLDUMP", "mysqldump")):
        values[name] = environment.get("DEPLOY_" + name, default)
        if not re.fullmatch(r"[A-Za-z0-9_/.-]+", values[name]) or values[name].startswith("-"):
            raise ValueError("Invalid executable path.")
    return values


def deploy(environment):
    values = settings(environment)
    archive = Path("dist/helpdesk.tar.gz")
    remote_script = Path("scripts/deploy/remote.sh")
    if not archive.is_file() or not remote_script.is_file():
        raise ValueError("Missing release archive or deployment script.")
    with archive.open("rb") as source:
        digest = hashlib.file_digest(source, "sha256").hexdigest()
    release = values["REVISION"] + "-" + values["RUN"]
    incoming = values["ROOT"] + "/incoming/" + release
    destination = values["USER"] + "@" + values["HOST"]
    with tempfile.TemporaryDirectory(prefix="helpdesk-ssh-") as directory:
        key, hosts = Path(directory) / "key", Path(directory) / "known_hosts"
        key.write_text(values["SSH_KEY"].replace("\r\n", "\n") + "\n", encoding="utf-8")
        hosts.write_text(values["KNOWN_HOSTS"].replace("\r\n", "\n") + "\n", encoding="utf-8")
        key.chmod(0o600)
        hosts.chmod(0o600)
        common = ["-i", str(key), "-o", "IdentitiesOnly=yes", "-o", "BatchMode=yes",
                  "-o", "StrictHostKeyChecking=yes", "-o", "UserKnownHostsFile=" + str(hosts),
                  "-o", "ConnectTimeout=20", "-o", "ServerAliveInterval=15", "-o", "ServerAliveCountMax=4"]
        ssh = ["ssh", *common, "-p", values["PORT"], destination]
        # Marker and shared state must be provisioned by the hosting owner, never inferred from FTP.
        check = " && ".join([
            "test -f " + shlex.quote(values["ROOT"] + "/.helpdesk-deploy-root"),
            "test -f " + shlex.quote(values["ROOT"] + "/shared/.env"),
            "test -d " + shlex.quote(values["ROOT"] + "/shared/storage"),
            "mkdir -p " + shlex.quote(values["ROOT"] + "/incoming"),
        ])
        subprocess.run([*ssh, check], check=True)
        for source, suffix in ((archive, ".tar.gz"), (remote_script, ".sh")):
            subprocess.run(["scp", *common, "-P", values["PORT"], str(source),
                            destination + ":" + incoming + suffix], check=True)
        command = shlex.join(["bash", incoming + ".sh", values["ROOT"], release, digest,
                              values["URL"], values["PHP"], values["MYSQLDUMP"], values["REVISION"]])
        subprocess.run([*ssh, command], check=True)


if __name__ == "__main__":
    try:
        deploy(os.environ)
    except (ValueError, OSError, subprocess.CalledProcessError) as error:
        # Do not dump environment, command arguments, subprocess output or secret contents.
        print("Deployment failed: " + (str(error) if isinstance(error, ValueError)
                                      else "SSH/transfer/remote command failed; inspect the step above."), file=sys.stderr)
        sys.exit(1)
