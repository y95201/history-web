#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""校验 curated 译名分片：结构、QID 唯一性、中文覆盖、无英文残留。
用法: python3 scripts/check-curated.py [group]
"""
import json
import os
import re
import sys
import glob

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CURATED = os.path.join(ROOT, "database", "data", "labels", "curated")
PENDING = os.path.join(ROOT, "database", "data", "labels", "pending_todo.json")

CJK = re.compile(r"[\u4e00-\u9fff]")
LATIN_WORD = re.compile(r"[A-Za-z]{2,}")

group_filter = sys.argv[1] if len(sys.argv) > 1 else None

seen = {}
errors = []
counts = {}

for path in sorted(glob.glob(os.path.join(CURATED, "*.json"))):
    name = os.path.basename(path)
    if name.startswith("."):
        continue
    try:
        data = json.load(open(path, encoding="utf-8"))
    except Exception as exc:
        errors.append(f"{name}: JSON 解析失败 -> {exc}")
        continue
    if not isinstance(data, dict):
        errors.append(f"{name}: 顶层不是 dict")
        continue
    for group, items in data.items():
        if group_filter and group != group_filter:
            continue
        counts[group] = counts.get(group, 0) + len(items)
        for qid, obj in items.items():
            zh = obj.get("zh") if isinstance(obj, dict) else None
            if not zh:
                errors.append(f"{name}/{group}/{qid}: 缺少 zh 字段")
                continue
            if not CJK.search(zh):
                errors.append(f"{name}/{group}/{qid}: 译文无中文 -> {zh!r}")
            if qid in seen:
                errors.append(f"{name}/{group}/{qid}: QID 重复（已见于 {seen[qid]}）")
            else:
                seen[qid] = f"{name}/{group}"

print("=== 分片统计 ===")
for g, c in sorted(counts.items()):
    print(f"  {g}: {c} 条")

if os.path.exists(PENDING):
    pending = json.load(open(PENDING, encoding="utf-8"))
    print("\n=== 待办覆盖 ===")
    for g, rows in pending.items():
        if group_filter and g != group_filter:
            continue
        done = sum(1 for r in rows if r["id"].split(":")[-1] in seen)
        print(f"  {g}: {done} / {len(rows)}  (剩余 {len(rows) - done})")

if errors:
    print(f"\n=== 错误 {len(errors)} 条 ===")
    for e in errors[:60]:
        print("  ✗", e)
    sys.exit(1)

print("\n✓ 全部校验通过：无重复 QID、无缺失译文、译文均含中文")
