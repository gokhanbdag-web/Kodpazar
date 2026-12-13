#!/usr/bin/env python3
"""Read-only check of the three public docs branches. Run: python3 verify-ecosystem-docs.py"""
import base64
import hashlib
import json
import re
import sys
from urllib.parse import quote
from urllib.request import Request, urlopen

REPOS = ("Kodpazar", "Pazardayiz", "Kuyumcu")
BRANCH = "docs/ecosystem-master-prompt"
FILES = ("ECOSYSTEM-MASTER-PROMPT.md", "ECOSYSTEM-COMPLETION-PLAN.md")
OWNER = "gokhanbdag-web"

def get(repo, suffix):
    url = "https://api.github.com/repos/" + OWNER + "/" + repo + "/" + suffix
    request = Request(url, headers={"Accept": "application/vnd.github+json",
                                    "User-Agent": "ecosystem-docs-readonly-verifier"})
    with urlopen(request, timeout=20) as response:
        return json.load(response)

def head(repo):
    return get(repo, "branches/" + quote(BRANCH, safe=""))["commit"]["sha"]

def read(repo, path, sha):
    doc = get(repo, "contents/" + quote(path, safe="") + "?ref=" + sha)
    if doc.get("encoding") != "base64":
        raise ValueError("Unsupported encoding: " + repo + "/" + path)
    raw = base64.b64decode("".join(doc["content"].split()), validate=True)
    blob = hashlib.sha1(b"blob " + str(len(raw)).encode("ascii") + b"\0" + raw).hexdigest()
    if blob != doc["sha"]:
        raise ValueError("Blob integrity mismatch: " + repo + "/" + path)
    return raw, blob

def main():
    before = {repo: head(repo) for repo in REPOS}
    records = {repo: {path: read(repo, path, before[repo]) for path in FILES} for repo in REPOS}
    if before != {repo: head(repo) for repo in REPOS}:
        raise ValueError("Branch changed during check; retry from live refs")
    for path in FILES:
        if any(records[repo][path] != records[REPOS[0]][path] for repo in REPOS[1:]):
            raise ValueError("Cross-repository mismatch: " + path + " " +
                             json.dumps({repo: records[repo][path][1] for repo in REPOS}))
    version = re.search(r"^Sürüm: ([0-9]+\.[0-9]+) ", records[REPOS[0]][FILES[0]][0].decode("utf-8"), re.M)
    if not version:
        raise ValueError("Master version missing")
    print(json.dumps({"status": "equal", "version": version.group(1), "heads": before,
                      "blobs": {path: records[REPOS[0]][path][1] for path in FILES},
                      "sha256": {path: hashlib.sha256(records[REPOS[0]][path][0]).hexdigest()
                                 for path in FILES}}, ensure_ascii=False, indent=2))

if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print("BLOCKED: " + str(error), file=sys.stderr)
        sys.exit(1)
