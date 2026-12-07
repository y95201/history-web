#!/usr/bin/env python3
"""从 pending_todo.json 导出指定区间/分组的待译清单。

用法:
  python scripts/export-batch.py events 1800 2300     # 事件第 1800-2300 条
  python scripts/export-batch.py people 0 500
输出 /tmp/batch_<group>_<start>_<end>.in.json（[[qid, en], ...]）
"""
import json
import sys

PENDING = "database/data/labels/pending_todo.json"


def main():
    group = sys.argv[1]
    start = int(sys.argv[2])
    end = int(sys.argv[3])
    rows = json.load(open(PENDING, encoding="utf-8"))[group]
    chunk = rows[start:end]
    out = [[r["id"].split(":")[-1], r["en"]] for r in chunk]
    path = f"/tmp/batch_{group}_{start}_{end}.in.json"
    json.dump(out, open(path, "w", encoding="utf-8"), ensure_ascii=False)
    print(f"{path} rows={len(out)}")


if __name__ == "__main__":
    main()
