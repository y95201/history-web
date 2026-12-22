#!/usr/bin/env python3
"""修复 fill-deploy.json 中 PHP 风格转义残渣（\\" / \\'）。

背景：载荷构建链上有一次 JSON 往返把双引号/单引号写成了字面反斜杠形式，
导致作品标题与库内实际值不一致，匹配失败（French 1946 论文那一条）。

只影响 2 条作品（works row135 / row333）的 6 个字段。
保持 indent=1 的原始序列化格式，避免 git diff 膨胀。
"""
import json
import re
import sys

PATH = 'database/data/zhwiki/fill-deploy.json'

# 字面反斜杠 + 引号 -> 仅引号
FIX = re.compile(r'\\(["\'])')

with open(PATH, encoding='utf-8') as f:
    payload = json.load(f)

changed = []


def walk(grp, idx, row):
    for key, val in row.items():
        if not isinstance(val, str):
            continue
        new = FIX.sub(r'\1', val)
        if new != val:
            row[key] = new
            changed.append((grp, idx, key, val[:70], new[:70]))


for grp, rows in payload.items():
    for i, row in enumerate(rows):
        if isinstance(row, dict):
            walk(grp, i, row)

if not changed:
    print('无需修改')
    sys.exit(0)

for grp, idx, key, old, new in changed:
    print(f'[{grp}] row{idx} .{key}')
    print(f'   旧: {old}')
    print(f'   新: {new}')

out = json.dumps(payload, ensure_ascii=False, indent=1)
with open(PATH, 'w', encoding='utf-8') as f:
    f.write(out)

print(f'\n已修复字段数: {len(changed)}')
print(f'文件大小: {len(out)} 字符')
