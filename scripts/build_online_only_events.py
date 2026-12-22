#!/usr/bin/env python3
"""装配「线上独有事件」的回填载荷。

线上库与本地库不是同一份快照：有几条历史事件在本地用另一套 QID（或自定义
slug）存放，线上则是新 QID。这类记录无法用 QID 匹配本地内容，必须按线上
自己的 QID 单独取正文。

取源优先级：
  1. 中文维基原生条目（直接用，无需翻译）
  2. 英文维基正文 + 本地离线机器翻译
  3. Wikidata 结构化元数据（标签/描述/日期/缔约方），生成诚实的说明文案
     并显式标注「尚未经过史学人工核验」

用法:
  python3 scripts/build_online_only_events.py
输出: $ENRICH_WORK/online_only_events.json   （payload 风格的 events 数组）
"""
import json
import os
import re
import subprocess
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')

# QID -> 中文维基条目标题（有中文原生条目的走这一档）
ZH_TITLE = {
    'Q179001': '布列斯特-立陶夫斯克条约 (乌克兰-同盟国)',
    'Q151187': '波茨坦会议',
    'Q36756': '水晶之夜',
}

# QID -> 英文维基条目标题（走离线翻译这一档）
EN_TITLE = {
    'Q3536859': 'Treaty of Paris (1802)',
    'Q19901716': 'Treaty of Paris (24 February 1812)',
    'Q19107458': 'Treaties of Örebro',
    'Q135897549': 'Treaty with the Sioux, 1858',
    'Q115762235': 'Anglo-Egyptian Slave Trade Convention',
    'Q179001': 'Treaty of Brest-Litovsk (Ukraine–Central Powers)',
    'Q151187': 'Potsdam Conference',
    'Q36756': 'Kristallnacht',
}

# 消歧义页等处可交叉印证的英文事实描述
CORROBORATION = {
    'Q1963719': '英文维基百科消歧义页记载：Treaty of Paris (4 October 1801)，'
                 '即俄罗斯与西班牙之间的最终和平条约。',
    'Q2518882': '英文维基百科消歧义页未单列此约，其条目以 “1802 treaty between '
                 'Habsburg and the Holy Roman Empire” 著录。',
}

TYPE_ZH = {
    'Q625298': '和平条约', 'Q131569': '条约', 'Q1143371': '土地条约',
    'Q476068': '条约', 'Q9557810': '公约', 'Q625994': '国际会议',
    'Q2300991': '停战协议', 'Q177716': '大规模暴力事件',
}
COUNTRY_ZH = {
    'Q30': '美国', 'Q142': '法国', 'Q183': '德国', 'Q145': '英国',
    'Q15180': '苏联', 'Q1206012': '纳粹德国', 'Q174193': '英国',
    'Q127861': '奥斯曼帝国埃及行省', 'Q444397': '明尼苏达苏族',
    'Q2540445': '瓦佩克特苏族',
}


def clean_zh(t):
    if not t:
        return ''
    try:
        import opencc
        t = opencc.OpenCC('t2s').convert(t)
    except Exception:
        pass
    t = re.sub(r'[ \t]+', ' ', t)
    t = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', t)
    t = re.sub(r'[（(][A-Za-z]{1,4}[）)]', '', t)
    t = re.sub(r'\s+([，。；：、！？])', r'\1', t)
    t = re.sub(r'(?<=\d) (?=\d{3}\b)', '', t)
    t = t.replace('（，）', '')
    # 去掉被清洗过程留下的空内容括号（如「（，或译为」->「（或译为」）
    t = re.sub(r'（(?=[^）]{0,4}[，,、])', '（', t)
    t = re.sub(r'\((?=[^\)]{0,4}[,、])', '(', t)
    # 括号不配对时，删掉落单的左括号
    if t.count('（') > t.count('）'):
        t = re.sub(r'（', '', t, count=t.count('（') - t.count('）'))
    if t.count('(') > t.count(')'):
        t = re.sub(r'\(', '', t, count=t.count('(') - t.count(')'))
    return t.strip()


def fmt_time(v):
    m = re.match(r'^([+-])(\d{4,})-(\d{2})-(\d{2})', v or '')
    if not m:
        return ''
    sign, y, mo, d = m.group(1), int(m.group(2)), int(m.group(3)), int(m.group(4))
    if sign == '-':
        y = -y
    if mo == 0:
        return f'{y}年'
    if d == 0:
        return f'{y}年{mo}月'
    return f'{y}年{mo}月{d}日'


def q(sql, db='myapp_online_test'):
    out = subprocess.run(
        ['mysql', '-h127.0.0.1', '-P3306', '-uroot', '-proot', '-N', '-B', db, '-e', sql],
        capture_output=True, text=True)
    if out.returncode != 0:
        print(out.stderr, file=sys.stderr)
        raise SystemExit(1)
    return [line.split('\t') for line in out.stdout.splitlines() if line != '']


def load_jsonl(path):
    if not os.path.exists(path):
        return {}
    out = {}
    for line in open(path, encoding='utf-8'):
        line = line.strip()
        if not line:
            continue
        try:
            r = json.loads(line)
        except Exception:
            continue
        out[r.get('title', '')] = r
    return out


def load_jsonl_key(path, key='id'):
    if not os.path.exists(path):
        return {}
    out = {}
    for line in open(path, encoding='utf-8'):
        line = line.strip()
        if not line:
            continue
        try:
            r = json.loads(line)
        except Exception:
            continue
        out[r.get(key, '')] = r
    return out


def main():
    meta = json.load(open(os.path.join(WORK, 'online_only_meta.json'), encoding='utf-8'))
    zh_clean = load_jsonl(os.path.join(WORK, 'oo_zh_clean.jsonl'))
    en_clean = load_jsonl(os.path.join(WORK, 'oo_en_clean.jsonl'))
    en_clean.update(load_jsonl(os.path.join(WORK, 'oo_en_extra_clean.jsonl')))
    zh_tr = load_jsonl_key(os.path.join(WORK, 'oo_en_trans_out.jsonl'))
    en_tr = load_jsonl_key(os.path.join(WORK, 'oo_en_extra_out.jsonl'))
    en_tr.update(zh_tr)
    desc_tr = load_jsonl_key(os.path.join(WORK, 'desc_oo_trans_out.jsonl'))

    qids = list(meta.keys())
    qlist = ','.join(f"'wikidata:{q}'" for q in qids)
    rows = q(f"SELECT id, external_id, title, title_en, event_type, start_year, "
             f"end_year, location_name FROM historical_events "
             f"WHERE external_id IN ({qlist})")

    out = []
    for rid, eid, title, title_en, etype, sy, ey, loc in rows:
        qid = eid.split(':', 1)[1] if ':' in eid else eid
        m = meta.get(qid, {})
        summary = detail = ''
        source = ''
        title_zh = None

        # 1) 中文维基原生条目
        zt = ZH_TITLE.get(qid)
        if zt and zt in zh_clean:
            z = zh_clean[zt]
            summary = clean_zh(z['summary'])
            detail = clean_zh(z['detail'])
            source = 'zhwiki'
            title_zh = zt.split(' (')[0]

        # 2) 英文维基正文 + 离线翻译
        if not detail:
            et = EN_TITLE.get(qid)
            if et and et in en_clean:
                e = en_clean[et]
                zh = en_tr.get(e['detail'], {}).get('zh', '')
                if zh:
                    detail = clean_zh(zh)
                    # 摘要取译文首句，保证中英文页面观感一致
                    mm = re.match(r'(.{25,200}?[。！？])', detail.replace('\n', ''))
                    summary = mm.group(1) if mm else detail[:180]
                    source = 'enwiki+mt'

        # 3) Wikidata 结构化元数据兜底
        if not detail:
            label_en = m.get('label_en') or title_en or ''
            desc_en = m.get('desc_zh') or m.get('desc_en') or ''
            if desc_en and not re.search(r'[\u4e00-\u9fff]', desc_en):
                desc_en = desc_tr.get(desc_en, {}).get('zh', desc_en)
            dates = []
            for c in m.get('claims', {}).get('P585', []):
                t = fmt_time(c.get('v'))
                if t:
                    dates.append(t)
            kind = ''
            for c in m.get('claims', {}).get('P31', []):
                kind = TYPE_ZH.get(c.get('v'), '')
                if kind:
                    break
            parties = []
            for pid in ('P17', 'P710'):
                for c in m.get('claims', {}).get(pid, []):
                    zh = COUNTRY_ZH.get(c.get('v'))
                    if zh and zh not in parties:
                        parties.append(zh)
            when = dates[0] if dates else (f'{sy}年' if sy and sy != 'NULL' else '')
            zh_label = m.get('label_zh')
            head = f'「{zh_label or label_en}」'
            if when:
                head += f'是{when}签订的一项{kind or "条约"}'
            else:
                head += f'是一项{kind or "条约"}'
            if parties:
                head += f'，维基数据标注的关联方包括{"、".join(parties)}'
            head += '。'
            body = [head]
            if label_en and label_en != title:
                body.append(f'英文原始名称：{label_en}。')
            if desc_en:
                body.append(f'其性质在维基数据中著录为：{desc_en.rstrip("。")}。')
            if CORROBORATION.get(qid):
                body.append(CORROBORATION[qid])
            body.append('本条目目前仅有结构化元数据，尚未经过史学人工核验，'
                        '条约的具体条款与影响有待补充考证。')
            detail = ''.join(body)
            summary = detail[:180]
            source = 'wikidata'

        # 中文标题：优先用维基中文名，否则用「年份 + 英文名」
        if not title_zh:
            zh_label = m.get('label_zh')
            if zh_label:
                title_zh = zh_label
            else:
                yr = sy if sy and sy != 'NULL' else ''
                base = (m.get('label_en') or title_en or title or '').strip()
                title_zh = f'{yr}年{base}' if yr and base else base

        out.append({
            'id': int(rid),
            'external_id': eid,
            'title': title,
            'title_zh': title_zh,
            'title_en': title_en,
            'summary': summary,
            'detail': detail,
            '_source': source,
        })

    for e in out:
        print(f"  {e['external_id']:<24} {e['title_zh']:<28} "
              f"[{e['_source']:<11}] summary={len(e['summary']):>4} detail={len(e['detail']):>5}")
    path = os.path.join(WORK, 'online_only_events.json')
    json.dump({'events': out}, open(path, 'w', encoding='utf-8'), ensure_ascii=False)
    print('->', path, f'({len(out)} 条)')


if __name__ == '__main__':
    main()
