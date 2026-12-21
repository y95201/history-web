#!/usr/bin/env python3
"""用结构化字段 + Wikidata 描述生成中文简介（无需翻译 API）。

思路:
  1. Wikidata 的 schema:description 提供一句话定义（英文）
  2. 结合库内已有的中文字段（类型/年份/地点/政权）套用中文句式模板
  3. 若描述已有中文版本则直接使用

用法: python3 build_tpl_descriptions.py --desc gap_desc.tsv --events gaps_events.json --out tpl.json
"""
import argparse
import json
import re

TYPE_CN = {
    'war': '战争',
    'politics': '政治事件',
    'international': '国际事件',
    'economy': '经济事件',
    'science': '科技事件',
    'society_culture': '社会文化事件',
    'disaster_health': '灾难与公共卫生事件',
    'colonial_independence': '殖民与独立运动',
}


def zh_sentence(title, desc, ev):
    """用中文句式模板生成简介"""
    year = ev.get('start_year')
    end = ev.get('end_year')
    typ = TYPE_CN.get(ev.get('event_type') or '', '历史事件')
    loc = ev.get('location_name') or ''
    time_str = f'{year}年' if year else '时间不详'
    if end and end != year:
        time_str = f'{year}—{end}年'

    parts = [f'{title}是{time_str}发生的一次{typ}']
    if loc:
        parts.append(f'，事发起因地/主要发生地为{loc}')
    if desc:
        parts.append(f'。{desc}')
    else:
        parts.append('。')
    return ''.join(parts)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--desc', required=True)
    ap.add_argument('--events', required=True)
    ap.add_argument('--out', required=True)
    args = ap.parse_args()

    descs = {}
    try:
        for line in open(args.desc, encoding='utf-8'):
            if '\t' in line:
                q, d = line.rstrip('\n').split('\t', 1)
                descs[q] = d
    except FileNotFoundError:
        pass
    print(f'descriptions: {len(descs)}')

    events = json.load(open(args.events, encoding='utf-8'))
    out = []
    zh_count = 0
    for e in events:
        q = (e.get('external_id') or '').replace('wikidata:', '')
        d = descs.get(q, '')
        # 判断是否为中文描述
        is_zh = bool(re.search(r'[一-鿿]', d))
        if is_zh:
            zh_count += 1
        out.append({
            'id': e['id'],
            'title': e.get('title', ''),
            'desc': d,
            'is_zh': is_zh,
            'event_type': e.get('event_type'),
            'start_year': e.get('start_year'),
            'end_year': e.get('end_year'),
            'location_name': e.get('location_name'),
        })
    print(f'events: {len(out)}, zh descriptions: {zh_count}')
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(out, f, ensure_ascii=False, indent=1)


if __name__ == '__main__':
    main()
