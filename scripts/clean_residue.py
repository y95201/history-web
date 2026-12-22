#!/usr/bin/env python3
"""清理回填正文里残留的 wikitext 模板碎片。

维基正文清洗时会把模板整段剥掉，但模板里的语言标注（{{lang|...}}、
{{langn}}、{{Nota bene}} 等）有时只剥掉一半，在正文里留下这些残渣：

  {{Infoboxcountry{{Center|国家进行曲：…}}}}   ->  '}法国…'
  乌尔姆之战（）是1805年…                    ->  '（）'
  卡尔·霍尔姆贝里（，），瑞典…                ->  '（，）'

这些残渣会直接显示在详情页上，必须清掉。本脚本同时做两件事：
  1. 就地清洗一个回填载荷 JSON（--payload）
  2. 生成「清洗后内容」的定向修复载荷，用于回写数据库（--emit-fix）

用法:
  python3 scripts/clean_residue.py --payload database/data/zhwiki/fill-zhwiki.json \
      --emit-fix $ENRICH_WORK/fix_residue.json
"""
import argparse
import json
import os
import re
import sys

# 模板碎片：孤立的 {{ 或 }}
RE_BRACE = re.compile(r'\{\{|\}\}')
# 空括号 / 只含分隔符的括号：（） （，） （；） () (,)
RE_EMPTY_PAREN = re.compile(r'[（(]\s*[，,；;、：:\s]*\s*[）)]')
# 缺右括号的左括号 + 分隔符（例如「水晶之夜（，或译为」）
RE_DANGLING = re.compile(r'[（(]\s*[，,、；;]\s*')
# 连续标点
RE_DUP_PUNCT = re.compile(r'([，。；：、！？])\1+')
# 标点前多余空格
RE_SPACE_PUNCT = re.compile(r'\s+([，。；：、！？])')


def clean(text: str) -> str:
    if not text:
        return ''
    t = RE_BRACE.sub('', text)
    # 先处理「缺右括号」的情况，再删空括号
    t = RE_DANGLING.sub('（', t)
    t = RE_EMPTY_PAREN.sub('', t)
    t = RE_DUP_PUNCT.sub(r'\1', t)
    t = RE_SPACE_PUNCT.sub(r'\1', t)
    t = re.sub(r'（\s*，', '（', t)
    t = re.sub(r'，\s*，', '，', t)
    # 括号配平检查：左括号多于右括号时去掉多余的左括号
    if t.count('（') > t.count('）'):
        t = t.replace('（', '', t.count('（') - t.count('）'))
    if t.count('(') > t.count(')'):
        t = t.replace('(', '', t.count('(') - t.count(')'))
    return t.strip()


def has_residue(text: str) -> bool:
    if not text:
        return False
    return bool(RE_BRACE.search(text) or RE_EMPTY_PAREN.search(text)
                or RE_DANGLING.search(text))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--payload', required=True, help='要清洗的回填载荷 JSON')
    ap.add_argument('--emit-fix', default=None,
                    help='输出清洗后的定向修复载荷（用于 --overwrite 回写数据库）')
    ap.add_argument('--write', action='store_true', help='就地覆盖 --payload 文件')
    ap.add_argument('--indent', type=int, default=4,
                    help='写回时的 JSON 缩进（保持原文件风格，便于 review）')
    a = ap.parse_args()

    payload = json.load(open(a.payload, encoding='utf-8'))
    fix = {'events': [], 'people': [], 'entities': [], 'works': []}
    stats = {}
    for kind, rows in payload.items():
        if not isinstance(rows, list):
            continue
        n = 0
        for r in rows:
            body = r.get('detail')
            if not body or not has_residue(body):
                continue
            new_body = clean(body)
            if new_body == body:
                continue
            n += 1
            r['detail'] = new_body
            if r.get('summary'):
                r['summary'] = clean(r['summary'])
            entry = dict(r)
            entry.pop('_source', None)
            fix[kind].append(entry)
        stats[kind] = n

    print('清洗条数:', stats)
    if a.write:
        json.dump(payload, open(a.payload, 'w', encoding='utf-8'),
                  ensure_ascii=False, indent=a.indent)
        print('已就地写回', a.payload)
    if a.emit_fix:
        json.dump(fix, open(a.emit_fix, 'w', encoding='utf-8'), ensure_ascii=False)
        print('->', a.emit_fix, f'(共 {sum(len(v) for v in fix.values())} 条)')


if __name__ == '__main__':
    main()
