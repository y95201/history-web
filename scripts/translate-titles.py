#!/usr/bin/env python3
"""把英文标题批量翻译成中文，生成回填映射表。

背景：atlas 数据集采集时把 Wikidata 英文标签写进了主标题，前端大量显示英文。
Wikidata 上这些冷门条目本身没有中文标签，只能靠机器翻译兜底。

翻译通道：MyMemory 公共 API（https://api.mymemory.translated.net/get）
说明：
  - 免费接口有日配额（匿名约 5000 字符/天，注册邮箱可提升），脚本按配额自动停并保存进度
  - 结果会带 "(原文)" 后缀，脚本会清理
  - 已翻译条目写入缓存文件，重跑只补未完成的

用法：
    python3 scripts/translate-titles.py --group=events --limit=100
    python3 scripts/translate-titles.py --all
    python3 scripts/translate-titles.py --status
"""

import argparse
import json
import os
import random
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from concurrent.futures import ThreadPoolExecutor, as_completed

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
API = "https://api.mymemory.translated.net/get"
OUT = os.path.join(ROOT, "database/data/labels/machine_zh_map.json")

# 组 -> (表, 主字段, 匹配键)
GROUPS = {
    "events": ("historical_events", "title", "qid"),
    "people": ("historical_people", "name", "qid"),
    "entities": ("political_entities", "name", "qid"),
    "works": ("historical_works", "title", "title"),
}

CJK = re.compile(r"[\u4e00-\u9fff]")


def read_env():
    env = {}
    path = os.path.join(ROOT, ".env")
    if not os.path.isfile(path):
        return env
    with open(path, encoding="utf-8") as fh:
        for line in fh:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def mysql_rows(env, table, field):
    """用 mysql CLI 读取，避免额外 Python 依赖。"""
    import subprocess

    q = (
        "SELECT `%s` AS k, `external_id` AS e FROM `%s` "
        "WHERE `%s` IS NOT NULL AND `%s` <> '' "
        "AND `%s` NOT REGEXP '[一-龥]'"
    )
    if field == "name":
        sql = (
            "SELECT `name` AS k, `external_id` AS e FROM `%s` "
            "WHERE `name` IS NOT NULL AND `name` <> '' "
            "AND `name` NOT REGEXP '[一-龥]'"
        ) % table
    else:
        sql = (
            "SELECT `%s` AS k, `external_id` AS e FROM `%s` "
            "WHERE `%s` IS NOT NULL AND `%s` <> '' "
            "AND `%s` NOT REGEXP '[一-龥]'"
        ) % (field, table, field, field, field)

    cmd = [
        "mysql", "-h", env.get("DB_HOST", "127.0.0.1"), "-P", env.get("DB_PORT", "3306"),
        "-u", env.get("DB_USERNAME", "root"), "-p" + env.get("DB_PASSWORD", ""),
        "-N", "-B", "--default-character-set=utf8mb4", env.get("DB_DATABASE", "myapp"), "-e", sql,
    ]
    try:
        out = subprocess.run(cmd, capture_output=True, timeout=120, check=True).stdout.decode("utf-8", "ignore")
    except FileNotFoundError:
        print("未找到 mysql 命令行工具", file=sys.stderr)
        sys.exit(2)
    except subprocess.CalledProcessError as exc:
        print("mysql 查询失败：", exc.stderr.decode("utf-8", "ignore")[:300], file=sys.stderr)
        sys.exit(2)

    rows = []
    for line in out.splitlines():
        if "\t" not in line:
            continue
        k, e = line.split("\t", 1)
        rows.append((k, e or ""))
    return rows


def clean(text):
    """去掉 MyMemory 附带的原文括号与多余序号。"""
    text = re.sub(r"\s*\([^()]*\)\s*$", "", text).strip()
    text = re.sub(r"^\d+[.、]\s*", "", text).strip()
    text = re.sub(r"\s+", " ", text)
    # 去掉中文字符之间被机器翻译插入的多余空格
    text = re.sub(r"(?<=[\u4e00-\u9fff])\s+(?=[\u4e00-\u9fff])", "", text)
    text = re.sub(r"\s+(?=[，。、：；！？（）《》])", "", text)
    return text


def translate(text, email=None):
    params = {"q": text, "langpair": "en|zh-CN"}
    if email:
        params["de"] = email
    url = API + "?" + urllib.parse.urlencode(params)
    last = None
    for attempt in range(4):
        try:
            req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0"})
            with urllib.request.urlopen(req, timeout=30) as resp:
                data = json.loads(resp.read().decode("utf-8"))
            break
        except urllib.error.HTTPError as exc:
            last = exc
            if exc.code in (429, 403):
                # 触发限流：退避等待后重试
                wait = min(90, 20 * (attempt + 1))
                time.sleep(wait)
                continue
            time.sleep(2 + attempt * 3)
        except Exception as exc:
            last = exc
            time.sleep(2 + attempt * 3)
    else:
        return None, "http:%s" % str(last)[:60]
    if data.get("responseStatus") != 200:
        return None, "status=%s %s" % (data.get("responseStatus"), data.get("responseDetails", ""))
    if data.get("quotaFinished"):
        return None, "QUOTA"
    zh = (data.get("responseData") or {}).get("translatedText") or ""
    if zh.upper().startswith("MYMEMORY WARNING"):
        return None, "quota-daily"
    zh = clean(zh)
    if not zh or not CJK.search(zh):
        return None, "no-chinese"
    return zh, None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--group", help="只处理某组：events/people/entities/works")
    ap.add_argument("--all", action="store_true", help="处理全部组")
    ap.add_argument("--limit", type=int, default=0, help="本次最多翻译多少条")
    ap.add_argument("--delay", type=float, default=0.35, help="每个工作线程的请求间隔秒数")
    ap.add_argument("--workers", type=int, default=6, help="并发线程数")
    ap.add_argument("--email", default=os.environ.get("MYMEMORY_EMAIL", ""), help="MyMemory 账号邮箱，用于提升额度")
    ap.add_argument("--output", default=OUT)
    ap.add_argument("--status", action="store_true", help="只打印进度")
    args = ap.parse_args()

    env = read_env()
    cache = {}
    if os.path.isfile(args.output):
        with open(args.output, encoding="utf-8") as fh:
            cache = json.load(fh)

    groups = list(GROUPS) if (args.all or not args.group) else [args.group]

    if args.status:
        for g in groups:
            print("%-10s 已翻译 %d 条" % (g, len(cache.get(g, {}))))
        return

    done = 0
    for g in groups:
        table, field, _ = GROUPS[g]
        rows = mysql_rows(env, table, field)
        pending = []
        for k, e in rows:
            key = e.split(":")[-1] if g != "works" else k
            if not key:
                continue
            # 只跳过已成功翻译的条目；失败项保留待重试（免费额度每日恢复）
            if (cache.get(g, {}).get(key) or {}).get("zh"):
                continue
            pending.append((key, k))
        # 去重
        seen = set()
        uniq = []
        for key, k in pending:
            if key in seen:
                continue
            seen.add(key)
            uniq.append((key, k))
        print("[%s] 待翻译 %d 条（已缓存 %d）" % (g, len(uniq), len(cache.get(g, {}))), flush=True)

        counter = {"n": 0, "quota": False}

        def work(item):
            key, original = item
            time.sleep(args.delay * random.uniform(0.8, 1.2))
            zh, err = translate(original, args.email)
            return key, original, zh, err

        with ThreadPoolExecutor(max_workers=args.workers) as pool:
            futures = [pool.submit(work, item) for item in uniq]
            for fut in as_completed(futures):
                key, original, zh, err = fut.result()
                if err in ("QUOTA", "quota-daily"):
                    # 免费额度耗尽：跳过该条（不写缓存，便于额度恢复后重试）
                    counter["quota"] = True
                    continue
                if err:
                    cache.setdefault(g, {})[key] = {"zh": None, "error": err}
                else:
                    cache.setdefault(g, {})[key] = {"zh": zh, "en": original, "source": "mymemory"}
                    done += 1
                    counter["n"] += 1
                    if counter["n"] % 50 == 0:
                        print("  已翻译 %d 条（最新：%s -> %s）" % (done, original[:26], zh), flush=True)
                        with open(args.output, "w", encoding="utf-8") as fh:
                            json.dump(cache, fh, ensure_ascii=False, indent=2)
                if args.limit and done >= args.limit:
                    break

        with open(args.output, "w", encoding="utf-8") as fh:
            json.dump(cache, fh, ensure_ascii=False, indent=2)
        if counter["quota"]:
            print("!! %s 组：MyMemory 免费额度已用尽（每日恢复），进度已保存，稍后重跑可续。" % g)
            break
        if args.limit and done >= args.limit:
            print("达到 --limit=%d，停止。" % args.limit)
            break

    print("\n完成：本次新增 %d 条；缓存文件 %s" % (done, args.output))
    for g in groups:
        ok = sum(1 for v in cache.get(g, {}).values() if v.get("zh"))
        print("  %-10s 成功 %d / 共 %d" % (g, ok, len(cache.get(g, {}))))


if __name__ == "__main__":
    main()
