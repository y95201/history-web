#!/usr/bin/env python3
"""把抓到的英文维基正文清洗成 summary/detail，再离线翻译成中文。

输出:
  /tmp/en_zh_clean.jsonl   {title, summary(英), detail(英)}
  /tmp/en_trans_in.jsonl   {id=英文原文, text=英文原文}  送翻译器
  /tmp/en_trans_out.jsonl  {id=英文原文, zh=中文译文}

用法:
  python3 scripts/clean_and_translate_en.py --clean
  python3 scripts/clean_and_translate_en.py --translate
"""
import argparse
import json
import os
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import en_wikitext_to_text as E  # noqa: E402
WORK = os.environ.get('ENRICH_WORK', '/tmp')

RAW_FILES = [WORK + '/en_articles.jsonl', WORK + '/en_redirect_articles.jsonl']
CLEAN = WORK + '/en_zh_clean.jsonl'
TIN = WORK + '/en_trans_in.jsonl'
TOUT = WORK + '/en_trans_out.jsonl'
MODEL = os.path.expanduser('~/.cache/argos-models/translate-en_zh-1_9')


def do_clean():
    n = short = 0
    seen = set()
    with open(CLEAN, 'a', encoding='utf-8') as fo:
        for raw in RAW_FILES:
            if not os.path.exists(raw):
                continue
            with open(raw, encoding='utf-8') as fi:
                lines = fi.readlines()
            for line in lines:
                line = line.strip()
                if not line:
                    continue
                try:
                    r = json.loads(line)
                except Exception:
                    continue
                title = r.get('title', '')
                if not title or title in seen:
                    continue
                seen.add(title)
                lead, secs = E.build(r.get('text', ''))
                summary, detail = E.summarize(lead, secs)
                if len(detail) < 80 or len(summary) < 20:
                    short += 1
                    continue
                fo.write(json.dumps({'title': title, 'summary': summary,
                                     'detail': detail}, ensure_ascii=False) + '\n')
                n += 1
                if n % 500 == 0:
                    fo.flush()
                    print(f'  cleaned {n} (short {short})', flush=True)
    print(f'clean done={n} short={short}', flush=True)

    # 只翻译 detail：中文摘要可由译文首句直接切出，省去一半翻译量
    items = {}
    with open(CLEAN, encoding='utf-8') as f:
        for line in f:
            try:
                r = json.loads(line)
            except Exception:
                continue
            t = (r.get('detail') or '').strip()
            if len(t) >= 10:
                items[t] = None
    with open(TIN, 'w', encoding='utf-8') as f:
        for t in items:
            f.write(json.dumps({'id': t, 'text': t}, ensure_ascii=False) + '\n')
    print(f'待翻译文本: {len(items)} -> {TIN}', flush=True)


def do_translate():
    if not os.path.exists(TIN):
        print('缺少', TIN, '请先 --clean', flush=True)
        return
    cmd = [sys.executable, os.path.join(os.path.dirname(os.path.abspath(__file__)),
                                        'translate_ct2.py'),
           '--model', MODEL, '--in', TIN, '--out', TOUT, '--resume',
           '--batch', '16', '--max-batch-tokens', '4096']
    subprocess.run(cmd, check=False)


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('--clean', action='store_true')
    ap.add_argument('--translate', action='store_true')
    a = ap.parse_args()
    if a.clean:
        do_clean()
    if a.translate:
        do_translate()
