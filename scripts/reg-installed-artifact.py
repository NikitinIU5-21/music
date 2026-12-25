"""Validate the approved ZIP and tar without extracting unchecked paths."""
import hashlib
import json
import pathlib
import re
import sys
import tarfile
import zipfile

NAMES = ("release.json", "baseline.json", "bundle.tar.gz")
def digest(data):
    return hashlib.sha256(data).hexdigest()

def validate(archive, output, target, baseline, approved):
    if not all(re.fullmatch(r"[a-f0-9]{40}", x) for x in (target, baseline)) or target == baseline:
        raise ValueError("invalid identifiers")
    with zipfile.ZipFile(archive) as z:
        if sorted(z.namelist()) != sorted((*NAMES, "SHA256SUMS")):
            raise ValueError("unexpected ZIP inventory")
        if any(i.file_size > 64 * 1024 * 1024 for i in z.infolist()):
            raise ValueError("oversized member")
        data = {n: z.read(n) for n in (*NAMES, "SHA256SUMS")}
    sums = "".join(f"{digest(data[n])}  {n}\n" for n in NAMES).encode()
    if data["SHA256SUMS"] != sums or digest(sums) != approved:
        raise ValueError("approval digest mismatch")
    release = json.loads(data["release.json"])
    server = json.loads(data["baseline.json"])
    if (release["version"], release["target"], release["baseline"]) != (1, target, baseline):
        raise ValueError("wrong release")
    if (server["baseline"], server["table_count"], server["pending"], server["backup_required"]) != (baseline, 27, [], True):
        raise ValueError("not a code-only installed Preview")
    import io
    expected = release["files"]
    seen = set()
    total = 0
    with tarfile.open(fileobj=io.BytesIO(data["bundle.tar.gz"]), mode="r:gz") as t:
        for member in t:
            name = member.name
            total += member.size
            if (not member.isfile() or not re.fullmatch(r"[A-Za-z0-9._/-]+", name)
                    or name.startswith("/") or any(p in ("", ".", "..", ".git") for p in name.split("/"))
                    or name in seen or name not in expected or total > 128 * 1024 * 1024):
                raise ValueError("unsafe or unexpected tar member")
            if digest(t.extractfile(member).read()) != expected[name]:
                raise ValueError("bundle file digest mismatch")
            seen.add(name)
    if seen != set(expected):
        raise ValueError("missing bundle files")
    output = pathlib.Path(output)
    output.mkdir(mode=0o700)
    for n, content in data.items():
        (output / n).write_bytes(content)

if __name__ == "__main__":
    validate(*sys.argv[1:])
