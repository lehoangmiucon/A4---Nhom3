#!/usr/bin/env python3
"""Build a Laravel runtime archive, never a copy of the working directory."""

import argparse
import io
import json
import os
from pathlib import Path
import re
import tarfile
import time


DIRECTORIES = ("app", "config", "lang", "public", "resources", "routes", "vendor")
DATABASE_DIRECTORIES = ("migrations", "factories", "seeders")
FILES = ("artisan", "composer.json", "composer.lock", "bootstrap/app.php", "bootstrap/providers.php")
PUBLIC_DATA = {"storage", "uploads", "upload", "avatars", "attachments"}


def allowed(path):
    if path.name == 'error_log' or path.suffix == '.log':
        return False
    if any(part == ".git" or part == "auth.json" or part.startswith(".env") for part in path.parts):
        return False
    if path.parts[0] == "public":
        if len(path.parts) > 1 and path.parts[1] in PUBLIC_DATA:
            return False
        if path.as_posix() in {"public/hot", "public/deployment.json"}:
            return False
    return True


def build(source, output, revision, release=None):
    source = source.resolve(strict=True)
    if not re.fullmatch(r"[a-f0-9]{40}", revision):
        raise ValueError("Revision must be a full Git commit SHA.")
    if release is not None and not re.fullmatch(revision + r"-[0-9]{1,17}-[0-9]{1,6}", release):
        raise ValueError("Release must match the commit and GitHub run/attempt.")
    for required in ("artisan", "composer.json", "composer.lock", "vendor/autoload.php",
                     "bootstrap/app.php", "public/index.php"):
        if not (source / required).is_file():
            raise ValueError("Missing runtime file: " + required)
    if (source / "vendor/phpunit").exists() or (source / "vendor/laravel/pint").exists():
        raise ValueError("Install production dependencies with composer install --no-dev first.")

    paths = {source / name for name in FILES if (source / name).exists()}
    roots = [source / name for name in DIRECTORIES]
    roots += [source / "database" / name for name in DATABASE_DIRECTORIES]
    roots += [source / "scripts/deploy"]
    for root in roots:
        if root.is_symlink():
            raise ValueError("Runtime root is a symlink: " + root.relative_to(source).as_posix())
        if not root.exists():
            continue
        for current, directories, files in os.walk(root, followlinks=False):
            current = Path(current)
            for name in list(directories):
                path = current / name
                relative = path.relative_to(source)
                if not allowed(relative):
                    directories.remove(name)
                elif path.is_symlink():
                    raise ValueError("Unexpected runtime symlink: " + relative.as_posix())
            for name in files:
                path = current / name
                relative = path.relative_to(source)
                if not allowed(relative):
                    continue
                if relative.parts[:2] == ("scripts", "deploy") and path.suffix != ".php":
                    continue
                if path.is_symlink():
                    raise ValueError("Unexpected runtime symlink: " + relative.as_posix())
                paths.add(path)

    # Validate the full list before creating any artifact.
    for path in paths:
        if path.is_symlink() or not path.is_file():
            raise ValueError("Runtime must contain regular files only.")
    output.parent.mkdir(parents=True, exist_ok=True)
    temporary = output.with_suffix(output.suffix + ".tmp")
    try:
        with tarfile.open(temporary, "w:gz") as archive:
            for path in sorted(paths):
                archive.add(path, arcname=path.relative_to(source).as_posix(), recursive=False)
            metadata = {"revision": revision}
            if release is not None:
                metadata["release"] = release
            metadata = json.dumps(metadata, sort_keys=True).encode() + b"\n"
            info = tarfile.TarInfo("public/deployment.json")
            info.size = len(metadata)
            info.mode = 0o644
            info.mtime = int(time.time())
            archive.addfile(info, io.BytesIO(metadata))
        temporary.replace(output)
    finally:
        if temporary.exists():
            temporary.unlink()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=Path.cwd())
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--revision", required=True)
    parser.add_argument("--release")
    arguments = parser.parse_args()
    try:
        build(arguments.source, arguments.output, arguments.revision, arguments.release)
    except (OSError, ValueError) as error:
        parser.exit(1, str(error) + "\n")
    print("Production release built: " + str(arguments.output))
