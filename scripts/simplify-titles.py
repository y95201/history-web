#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""把库中主字段的繁体中文统一转成简体（幂等）。

背景：Wikidata 中文镜像有时取到 zh-hant 变体（如「海-埃蘭條約」），
与人工精修分片的简体译名风格不一致。此脚本对五张历史表的主字段做 t2s 规范化，
英文副字段保持不变。

用法:
  python3 scripts/simplify-titles.py            # 执行
  python3 scripts/simplify-titles.py --dry-run  # 仅统计
"""
import json
import os
import re
import subprocess
import sys
import tempfile

try:
    import opencc
except ImportError:
    sys.exit("缺少 opencc，请先执行：pip3 install opencc-python-reimplemented")

CONVERTER = opencc.OpenCC("t2s")
CJK = re.compile(r"[\u4e00-\u9fff]")
# 代理对（扩展 B 区及以后的生僻字）：字体覆盖差、可读性反而更差，转换后出现则放弃转换
NON_BMP = re.compile(r"[\U00010000-\U0010FFFF]")


def to_simplified(text: str) -> str:
    """繁转简；若结果引入 BMP 外的生僻字，则保留原文。"""
    simp = CONVERTER.convert(text)
    if NON_BMP.search(simp):
        return text
    return simp


ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# 表 => (主字段, 英文副字段)
TARGETS = [
    ("historical_events", "title", "title_en"),
    ("historical_people", "name", "name_en"),
    ("political_entities", "name", "name_en"),
    ("historical_works", "title", "title_en"),
    ("historical_places", "name", "name_en"),
]


def read_env() -> dict:
    env = {}
    with open(os.path.join(ROOT, ".env"), encoding="utf-8") as fh:
        for line in fh:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def mysql_cmd(env: dict) -> list:
    return [
        "mysql",
        "-h", env.get("DB_HOST", "127.0.0.1"),
        "-P", env.get("DB_PORT", "3306"),
        "-u", env.get("DB_USERNAME", "root"),
        f"-p{env.get('DB_PASSWORD', '')}",
        env.get("DB_DATABASE", "myapp"),
        "-N", "-B",
    ]


def run_sql(env: dict, sql: str) -> str:
    proc = subprocess.run(
        mysql_cmd(env), input=sql, capture_output=True, text=True, cwd=ROOT
    )
    if proc.returncode != 0:
        raise RuntimeError(proc.stderr.strip()[:500])
    return proc.stdout


def sql_quote(s: str) -> str:
    out = []
    for ch in s:
        if ch == "\\":
            out.append("\\\\")
        elif ch == "'":
            out.append("''")
        elif ch == "\n":
            out.append("\\n")
        elif ch == "\r":
            out.append("\\r")
        elif ch == "\x00":
            out.append("\\0")
        else:
            out.append(ch)
    return "'" + "".join(out) + "'"


def main():
    dry = "--dry-run" in sys.argv
    env = read_env()

    plan = []
    for table, main_col, _en_col in TARGETS:
        sql = (
            f"SELECT JSON_ARRAY(id, {main_col}) FROM {table} "
            f"WHERE {main_col} IS NOT NULL AND {main_col} <> '' "
            f"AND {main_col} REGEXP '[一-龥]';"
        )
        raw = run_sql(env, sql)
        changed = []
        for line in raw.splitlines():
            line = line.strip()
            if not line:
                continue
            try:
                row = json.loads(line)
            except json.JSONDecodeError:
                continue
            rid, txt = row[0], row[1]
            if not txt:
                continue
            simp = to_simplified(txt)
            if simp != txt:
                changed.append((rid, txt, simp))

        if not changed:
            print(f"[ok  ] {table}: 无需转换")
            continue

        print(f"[conv] {table}: {len(changed)} 条含繁体待转简体")
        for rid, old, new in changed[:3]:
            print(f"         #{rid}: {old}  ->  {new}")
        plan.append((table, main_col, changed))

    total = sum(len(c) for _, _, c in plan)
    print(f"\n合计待转换：{total} 条")
    if dry or total == 0:
        print("dry-run：未写入。" if dry else "无需写入。")
        return

    for table, main_col, changed in plan:
        for i in range(0, len(changed), 300):
            batch = "\n".join(
                f"UPDATE {table} SET {main_col} = {sql_quote(new)} WHERE id = {rid};"
                for rid, _old, new in changed[i: i + 300]
            )
            run_sql(env, "START TRANSACTION;\n" + batch + "\nCOMMIT;")
        print(f"[done] {table}: 已更新 {len(changed)} 条")

    print("繁简统一完成。")


if __name__ == "__main__":
    main()
