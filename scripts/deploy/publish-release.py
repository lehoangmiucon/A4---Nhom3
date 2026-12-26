#!/usr/bin/env python3
"""Publish an immutable build, then wait for cPanel Cron to confirm activation."""

import hashlib
import json
import os
from pathlib import Path
import re
import sys
import tarfile
import time
import urllib.error
import urllib.request
from urllib.parse import urlsplit


def identity(environment):
    repository = environment.get("GITHUB_REPOSITORY", "")
    revision = environment.get("GITHUB_SHA", "")
    run = environment.get("GITHUB_RUN_ID", "")
    attempt = environment.get("GITHUB_RUN_ATTEMPT", "")
    if not re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", repository):
        raise ValueError("Invalid repository.")
    if not re.fullmatch(r"[a-f0-9]{40}", revision) or not re.fullmatch(r"[0-9]{1,17}", run) or not re.fullmatch(r"[0-9]{1,6}", attempt):
        raise ValueError("Invalid release identity.")
    return repository, revision, revision + "-" + run + "-" + attempt


def github_request(method, url, body, content_type, token):
    data = json.dumps(body).encode() if isinstance(body, dict) else body
    request = urllib.request.Request(url, data=data, method=method, headers={
        "Authorization": "Bearer " + token, "Accept": "application/vnd.github+json",
        "Content-Type": content_type, "X-GitHub-Api-Version": "2022-11-28",
    })
    # Upload URLs are built locally. Never forward the token through an HTTP redirect.
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args, **kwargs):
            return None

    with urllib.request.build_opener(NoRedirect()).open(request, timeout=180) as response:
        return json.load(response)


def publish_release(environment, archive=Path("dist/helpdesk.tar.gz"), request=github_request):
    repository, revision, release = identity(environment)
    token = environment.get("GH_TOKEN", "")
    if not token:
        raise ValueError("Missing job-scoped GitHub token.")
    with tarfile.open(archive) as tar:
        metadata = json.load(tar.extractfile("public/deployment.json"))
    if metadata.get("revision") != revision or metadata.get("release") != release:
        raise ValueError("Artifact does not match this commit/run.")
    with archive.open("rb") as source:
        checksum = hashlib.file_digest(source, "sha256").hexdigest()
    manifest = {"schema": 1, "release": release, "revision": revision, "sha256": checksum}
    tag = "helpdesk-deploy-" + release
    api = "https://api.github.com/repos/" + repository + "/releases"
    created = request("POST", api, {"tag_name": tag, "target_commitish": revision,
                      "name": "Helpdesk build " + revision[:7] + " (" + release[41:] + ")",
                      "body": "Build passed CI. cPanel Cron activation is verified separately by the deployment job.",
                      "draft": True, "prerelease": True, "make_latest": "false"}, "application/json", token)
    release_id = str(created["id"])
    if not release_id.isdigit():
        raise ValueError("Invalid GitHub release response.")
    upload = "https://uploads.github.com/repos/" + repository + "/releases/" + release_id + "/assets?name="
    request("POST", upload + "helpdesk.tar.gz", archive.read_bytes(), "application/gzip", token)
    request("POST", upload + "manifest.json", json.dumps(manifest).encode(), "application/json", token)
    request("PATCH", api + "/" + release_id, {"draft": False}, "application/json", token)
    print("Published complete build: " + tag)
    return manifest


def read_https(url):
    request = urllib.request.Request(url, headers={"Cache-Control": "no-cache", "User-Agent": "Helpdesk-Deploy-Check/1"})
    with urllib.request.urlopen(request, timeout=20) as response:
        return response.read(16384)


def wait_for_deployment(environment, get=read_https, sleep=time.sleep, monotonic=time.monotonic):
    _, revision, release = identity(environment)
    url = environment.get("DEPLOY_URL", "").rstrip("/")
    parsed = urlsplit(url)
    if parsed.scheme != "https" or not parsed.hostname or parsed.username or parsed.password or parsed.query or parsed.fragment:
        raise ValueError("DEPLOY_URL must be an HTTPS application base URL.")
    timeout = int(environment.get("DEPLOY_WAIT_SECONDS", "900"))
    if not 30 <= timeout <= 1800:
        raise ValueError("DEPLOY_WAIT_SECONDS must be between 30 and 1800.")
    deadline = monotonic() + timeout
    while monotonic() < deadline:
        try:
            metadata = json.loads(get(url + "/deployment.json?release=" + release))
            if metadata.get("revision") == revision and metadata.get("release") == release:
                get(url + "/up?release=" + release)
                print("Confirmed healthy deployment: " + release)
                return
        except (urllib.error.URLError, OSError, ValueError, TypeError):
            pass
        sleep(10)
    raise TimeoutError("Build published but cPanel activation was not confirmed. Inspect private Cron logs; timeout does not cancel server work.")


if __name__ == "__main__":
    try:
        if sys.argv[1:] == ["--wait"]:
            wait_for_deployment(os.environ)
        elif not sys.argv[1:]:
            publish_release(os.environ)
        else:
            raise ValueError("Only --wait is supported.")
    except Exception as error:
        if isinstance(error, (ValueError, TimeoutError)):
            print(str(error), file=sys.stderr)
        else:
            print("GitHub build publication failed; credentials were not printed.", file=sys.stderr)
        sys.exit(1)
