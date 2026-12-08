#!/usr/bin/env python3
"""
Builds a release zip of a plugin folder (free or Pro) without development files.

Usage:  python3 bin/build-zip.py <plugin-folder> <output-folder>
The zip contains one top-level folder named like the plugin folder, and leaves out bin/, VCS files,
backups and OS junk. The version is read from the main plugin file header.
"""
import os
import re
import sys
import zipfile

SKIP_DIRS = {'bin', '.git', '.github', 'node_modules', '__MACOSX'}
SKIP_FILES = {'.DS_Store', '.gitignore', '.distignore'}
SKIP_SUFFIX = ('.bak', '.orig', '.swp', '~')


def main():
    src = os.path.abspath(sys.argv[1])
    out = os.path.abspath(sys.argv[2])
    slug = os.path.basename(src)
    main_file = os.path.join(src, slug + '.php')
    version = re.search(r'^\s*\*\s*Version:\s*(\S+)', open(main_file, encoding='utf-8').read(), re.M).group(1)
    os.makedirs(out, exist_ok=True)
    target = os.path.join(out, '%s-%s.zip' % (slug, version))
    count = 0
    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as z:
        for root, dirs, files in os.walk(src):
            dirs[:] = sorted(d for d in dirs if d not in SKIP_DIRS)
            for f in sorted(files):
                if f in SKIP_FILES or f.endswith(SKIP_SUFFIX):
                    continue
                path = os.path.join(root, f)
                z.write(path, os.path.join(slug, os.path.relpath(path, src)))
                count += 1
    print('%s: %d files, %.1f MB' % (target, count, os.path.getsize(target) / 1048576))


if __name__ == '__main__':
    main()
