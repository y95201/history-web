#!/usr/bin/env python3
"""为没有维基百科条目的记录生成兜底的中文结构化描述。

这些条目在中文维基与英文维基都不存在（或抓取失败），因此用库内结构化字段
（类型、年份、地点、置信度等）拼装一段诚实的中文说明，并标注数据来源与
未核验状态——比留空「暂无详细内容」对读者更有用。

用法: python3 scripts/build_fallback_text.py
输出: /tmp/fallback_events.json / _people.json / _entities.json / _works.json
"""
import json
import os
WORK = os.environ.get('ENRICH_WORK', '/tmp')

EVENT_TYPE_ZH = {
    'war': '战争',
    'politics': '政治',
    'international': '国际关系',
    'disaster_health': '灾难与公共卫生',
    'culture': '文化',
    'science': '科技',
    'economy': '经济',
    'religion': '宗教',
    'exploration': '探索与航行',
    'social': '社会运动',
}

CONFIDENCE_ZH = {
    'probable': '可能',
    'verified': '已核验',
    'disputed': '存在争议',
    'uncertain': '不确定',
}

TYPE_ZH = {
    'state': '邦/国',
    'empire': '帝国',
    'kingdom': '王国',
    'republic': '共和国',
    'dynasty': '王朝',
    'province': '行省',
    'colony': '殖民地',
    'confederation': '联盟',
    'city': '城市',
    'government': '政权',
}

WORK_TYPE_ZH = {
    'book': '著作',
    'document': '文献',
    'treaty': '条约',
    'law': '法令',
    'chronicle': '编年史',
    'newspaper': '报刊',
    'inscription': '铭文',
    'codex': '法典',
}


def load(path):
    if not os.path.exists(path):
        return []
    return [json.loads(l) for l in open(path, encoding='utf-8') if l.strip()]


def year_span(a, b):
    if a and b and b != a:
        return f"{a}年至{b}年"
    if a:
        return f"{a}年"
    return ""


def build_events():
    out = []
    for r in load(WORK + '/gaps_rich.tsv'):
        parts = []
        tz = EVENT_TYPE_ZH.get(r.get('event_type'), '历史')
        span = year_span(r.get('start_year'), r.get('end_year'))
        head = f"「{r['title']}」是{span}发生的一次{tz}类历史事件" if span else \
               f"「{r['title']}」是一次{tz}类历史事件"
        parts.append(head + "。")
        loc = r.get('location_name')
        if loc:
            parts.append(f"发生地点为{loc}。")
        en = (r.get('title_en') or '').strip()
        if en and en != r['title']:
            parts.append(f"英文原名：{en}。")
        if r.get('external_id'):
            parts.append(f"本条目依据 Wikidata 条目 {r['external_id'].split(':')[-1]} 建立。")
        conf = CONFIDENCE_ZH.get(r.get('confidence_level'), '未标注')
        note = r.get('controversy_note') or ''
        tail = f"当前条目置信度为「{conf}」，"
        if note and '尚未经过史学人工核验' not in note:
            tail += note + " "
        if '尚未经过史学人工核验' not in note:
            tail += "尚未经过史学人工核验，"
        tail += "正文细节有待补充。"
        parts.append(tail)
        out.append({
            'id': r['id'],
            'summary': parts[0],
            'detail': ''.join(parts),
            'source': 'fallback-structured',
        })
    return out


def build_people():
    out = []
    for r in load(WORK + '/gaps_people_rich.tsv'):
        parts = []
        name = r['name']
        b, d = r.get('birth_year'), r.get('death_year')
        span = f"{b}—{d}年" if b and d else (f"{b}年" if b else '')
        occ = r.get('occupation')
        if span and occ:
            lead = f"{name}（{span}）是一位{occ}。"
        elif span:
            lead = f"{name}（{span}）是一位历史人物。"
        else:
            lead = f"{name}是一位历史人物。"
        parts.append(lead)
        bp = r.get('birth_place')
        if bp:
            parts.append(f"出生地为{bp}。")
        if r.get('gender'):
            parts.append(f"性别：{r['gender']}。")
        if r.get('external_id'):
            parts.append(f"本条目依据 Wikidata 条目 {r['external_id'].split(':')[-1]} 建立。")
        parts.append("当前条目尚未经过史学人工核验，详细生平资料有待补充。")
        out.append({
            'id': r['id'],
            'summary': lead,
            'detail': ''.join(parts),
            'source': 'fallback-structured',
        })
    return out


def build_entities():
    out = []
    for r in load(WORK + '/gaps_entities_rich.tsv'):
        parts = []
        tz = TYPE_ZH.get(r.get('type'), '政治实体')
        span = year_span(r.get('start_year'), r.get('end_year'))
        lead = f"{r['name']}是一处{span}存在的{tz}。" if span else \
               f"{r['name']}是一个{tz}。"
        parts.append(lead)
        cap = r.get('capital')
        if cap:
            parts.append(f"首都在{cap}。")
        if r.get('external_id'):
            parts.append(f"本条目依据 Wikidata 条目 {r['external_id'].split(':')[-1]} 建立。")
        conf = CONFIDENCE_ZH.get(r.get('confidence_level'), '未标注')
        parts.append(f"当前条目置信度为「{conf}」，尚未经过史学人工核验。")
        out.append({
            'id': r['id'],
            'detail': ''.join(parts),
            'source': 'fallback-structured',
        })
    return out


def build_works():
    out = []
    for r in load(WORK + '/gaps_works_rich.tsv'):
        parts = []
        tz = WORK_TYPE_ZH.get(r.get('work_type'), '文献')
        y = r.get('created_year') or r.get('creation_start_year')
        title = r['title'].strip()
        if title.startswith('《') and title.endswith('》'):
            title = title[1:-1]
        lead = f"《{title}》是一部创作于{y}年的{tz}。" if y else f"《{title}》是一部{tz}。"
        parts.append(lead)
        # 冷门著作往往没有中文条目，英文原名是重要的检索线索
        en = (r.get('title_en') or '').strip()
        if en and en != title:
            parts.append(f"英文原名：{en}。")
        if r.get('creator_display'):
            parts.append(f"作者或编者：{r['creator_display']}。")
        if r.get('origin_location'):
            parts.append(f"成书或出版地：{r['origin_location']}。")
        if r.get('source_url'):
            parts.append(f"来源链接：{r['source_url']}。")
        parts.append("本条目目前仅有结构化元数据，尚未经过史学人工核验，作品内容简介有待补充。")
        out.append({
            'id': r['id'],
            'detail': ''.join(parts),
            'source': 'fallback-structured',
        })
    return out


if __name__ == '__main__':
    for name, data in (('events', build_events()), ('people', build_people()),
                       ('entities', build_entities()), ('works', build_works())):
        path = f'{WORK}/fallback_{name}.json'
        json.dump(data, open(path, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
        print(f'{name}: {len(data)} -> {path}')
