import hashlib
import importlib.util
import io
import json
import pathlib
import tarfile
import tempfile
import zipfile

spec = importlib.util.spec_from_file_location("validator", pathlib.Path(__file__).with_name("reg-installed-artifact.py"))
v = importlib.util.module_from_spec(spec)
spec.loader.exec_module(v)
A, B = "a"*40, "b"*40
def make(root, *, pending=None, member="public/index.php", kind=tarfile.REGTYPE, bad_hash=False):
    data = b"fixture"
    bundle = io.BytesIO()
    with tarfile.open(fileobj=bundle, mode="w:gz") as t:
        m = tarfile.TarInfo(member)
        m.type = kind
        m.size = len(data) if kind == tarfile.REGTYPE else 0
        t.addfile(m, io.BytesIO(data) if m.size else None)
    files = {
        "release.json": json.dumps({"version":1,"target":B,"baseline":A,"files":{"public/index.php":"0"*64 if bad_hash else v.digest(data)}}).encode(),
        "baseline.json": json.dumps({"baseline":A,"table_count":27,"pending":pending or [],"backup_required":True}).encode(),
        "bundle.tar.gz": bundle.getvalue(),
    }
    sums = "".join(f"{v.digest(files[n])}  {n}\n" for n in v.NAMES).encode()
    archive = root/"a.zip"
    with zipfile.ZipFile(archive, "w") as z:
        for name, content in files.items():
            z.writestr(name,content)
        z.writestr("SHA256SUMS",sums)
    return archive,v.digest(sums)

with tempfile.TemporaryDirectory() as d:
    root = pathlib.Path(d)
    archive, digest = make(root)
    v.validate(archive, root/"ok", B, A, digest)
    assert (root/"ok"/"bundle.tar.gz").exists()
    def rejected(**kwargs):
        archive, digest = make(root, **kwargs)
        try:
            v.validate(archive, root/"bad", B, A, digest)
        except ValueError:
            assert not (root/"bad").exists()
            return
        raise AssertionError("unsafe artifact accepted")
    rejected(pending=["mvd/new"])
    rejected(member="../public/index.php")
    rejected(kind=tarfile.SYMTYPE)
    rejected(bad_hash=True)
    archive, digest = make(root)
    for target, baseline, approval in [(B,A,"0"*64),(A,B,digest),(B,"BOOTSTRAP",digest)]:
        try:
            v.validate(archive, root/"bad", target,baseline,approval)
        except ValueError:
            continue
        raise AssertionError("wrong approval accepted")
print("INSTALLED_ARTIFACT_TEST_OK")
