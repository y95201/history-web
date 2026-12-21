#!/usr/bin/env python3
"""用 MyMemory 翻译英文正文为中文（带本地缓存，按配额节流）。

MyMemory 匿名/带邮箱配额约 2~5 万字符/天，因此：
  1. 只翻译导语（lead），不翻全文，控制字符消耗
  2. 结果写入缓存 JSONL，重跑不重复消耗配额
  3. 遇 quotaFinished 立即停止，等待下个额度窗口

用法: python3 translate_en_zh.py --in en_text.jsonl --out zh_text.jsonl --cache cache.jsonl
"""
import argparse
import json
import os
import re
import sys
import time
import urllib.parse
import urllib.request
import urllib.error

API = 'https://api.mymemory.translated.net/get'
EMAIL = os.environ.get('MM_EMAIL', 'history-enrich@example.com')


def translate(text, max_len=480):
    """翻译一段文本；返回 (译文, 状态)"""
    if not text:
        return '', 'empty'
    chunk = text[:max_len]
    q = urllib.parse.urlencode({
        'q': chunk, 'langpair': 'en|zh-CN', 'de': EMAIL, 'mt': '1',
    })
    req = urllib.request.Request(f'{API}?{q}', headers={'User-Agent': 'Mozilla/5.0'})
    try:
        d = json.loads(urllib.request.urlopen(req, timeout=30).read().decode())
    except urllib.error.HTTPError as e:
        body = e.read().decode()[:200]
        if 'MYMEMORY WARNING' in body or e.code == 429:
            return '', 'quota'
        return '', f'http{e.code}'
    except Exception as e:
        return '', f'err:{e}'
    if d.get('quotaFinished'):
        return '', 'quota'
    if d.get('responseStatus') != 200:
        return '', f"status{d.get('responseStatus')}"
    out = (d.get('responseData') or {}).get('translatedText', '')
    if 'MYMEMORY WARNING' in out:
        return '', 'quota'
    return out, 'ok'


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--in', dest='inp', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--cache', default='mm_cache.jsonl')
    ap.add_argument('--limit', type=int, default=0)
    ap.add_argument('--max-chars', type=int, default=20000)
    args = ap.parse_args()

    cache = {}
    if os.path.exists(args.cache):
        for line in open(args.cache, encoding='utf-8'):
            try:
                r = json.loads(line)
                cache[r['key']] = r['zh']
            except Exception:
                pass
    print(f'cache entries: {len(cache)}', flush=True)

    done_titles = set()
    if os.path.exists(args.out):
        for line in open(args.out, encoding='utf-8'):
            try:
                done_titles.add(json.loads(line)['title'])
            except Exception:
                pass

    records = []
    for line in open(args.inp, encoding='utf-8'):
        try:
            r = json.loads(line)
        except Exception:
            continue
        if r.get('title') in done_titles:
            continue
        records.append(r)
    if args.limit:
        records = records[:args.limit]
    print(f'to translate: {len(records)}', flush=True)

    used = 0
    ok = 0
    stopped = False
    cf = open(args.cache, 'a', encoding='utf-8')
    of = open(args.out, 'a', encoding='utf-8')
    for i, r in enumerate(records):
        lead = r.get('lead', '')
        if not lead:
            continue
        key = r['title']
        if key in cache:
            zh = cache[key]
        else:
            zh, st = translate(lead)
            if st == 'quota':
                print(f'QUOTA EXHAUSTED at record {i+1}, used ~{used} chars. Stopping.', flush=True)
                stopped = True
                break
            if st != 'ok':
                print(f'  skip {key}: {st}', flush=True)
                continue
            used += len(lead[:480])
            cf.write(json.dumps({'key': key, 'zh': zh}, ensure_ascii=False) + '\n')
            cf.flush()
        of.write(json.dumps({
            'title': key,
            'summary': zh,
            'detail': zh,
        }, ensure_ascii=False) + '\n')
        of.flush()
        ok += 1
        if ok % 20 == 0:
            print(f'  translated {ok}, chars ~{used}', flush=True)
        if used >= args.max_chars:
            print(f'char budget reached (~{used}), stopping', flush=True)
            stopped = True
            break
        time.sleep(0.25)
    cf.close()
    of.close()
    print(f'done translated={ok} chars~{used} stopped_early={stopped}', flush=True)


if __name__ == '__main__':
    main()
