#!/usr/bin/env python3
"""Build the dependency-free, single-root WordPress plugin ZIP."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib
import re

root = Path(__file__).resolve().parents[1]
dist = root / 'dist'
dist.mkdir(exist_ok=True)
version = re.search(r"'SCE_VERSION', '([^']+)'", (root / 'seo-content-engine.php').read_text()).group(1)
archive = dist / f'seo-content-engine-{version}.zip'
paths = [root / p for p in ('seo-content-engine.php', 'uninstall.php', 'readme.txt', 'README.md', 'CHANGELOG.md', 'LICENSE')]
for folder in ('includes', 'assets', 'languages', 'templates'):
    paths.extend(p for p in (root / folder).rglob('*') if p.is_file())
paths.extend(root / 'docs' / p for p in ('SETUP-RU.md', 'ARCHITECTURE.md', 'TEST-REPORT.md', 'content-plan-example.csv'))
with ZipFile(archive, 'w', ZIP_DEFLATED) as out:
    for path in sorted(paths):
        out.write(path, 'seo-content-engine/' + str(path.relative_to(root)))
with ZipFile(archive) as check:
    assert check.testzip() is None
    assert 'seo-content-engine/seo-content-engine.php' in check.namelist()
    assert all(n.startswith('seo-content-engine/') and '..' not in Path(n).parts for n in check.namelist())
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
(archive.with_suffix('.zip.sha256')).write_text(digest + '  ' + archive.name + '\n')
print(f'{archive} ({archive.stat().st_size} bytes)\nSHA256 {digest}')
