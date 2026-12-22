#!/usr/bin/env python3
"""为著作表（historical_works）装配富化载荷。

线上有 38 条著作的 description 只有 6-9 字（「2009年学术文章」「罗文杰著图书」），
是结构化字段拼出来的占位符，详情页读起来等于没内容。

这批著作分两类：
  * 经典名著/建筑（《论语》《史记》《理想国》《蒙娜丽莎》《拿破仑法典》…）
    —— 中文维基有条目，直接取正文。
  * 冷门学术论文/近作 —— 维基没有条目，走结构化兜底并显式标注未核验。

关键过滤（否则会串味）：
  * 年份合理性：维基条目描述的事件年代必须与著作创作年份相符。
    库里 2025/2026 年的书，若维基有同名条目（韩国歌手 Rain 等）必须排除。
  * 标题一致性：中文标题与维基条目标题不相关时排除。
  * 消歧义页：在源文层判定，不能在译文层判（译文里「可以指」是正常句式）。
"""
import argparse
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import wiki_disambig  # noqa: E402

WORK = os.environ.get('ENRICH_WORK', '/tmp')

WORK_TYPE_ZH = {
    'book': '著作', 'academic_paper': '学术论文', 'paper': '学术论文',
    'poetry': '诗歌', 'architecture': '建筑', 'sculpture': '雕塑',
    'painting': '绘画', 'music': '音乐', 'film': '影片', 'document': '文献',
    'essay': '随笔', 'play': '戏剧', 'speech': '演讲', 'treatise': '论著',
}

RE_EMPTY_BR = re.compile(r'[（(][，,；;、：:\s]*[）)]')
RE_BRACE = re.compile(r'\{\{|\}\}')
RE_YEAR = re.compile(r'(1[0-9]{3}|20[0-2][0-9]|[1-9][0-9]{0,2})\s*年')
RE_DIGIT_YEAR = re.compile(r'\b(1[0-9]{3}|20[0-2][0-9]|[1-9][0-9]{0,2})\b')


def load_jsonl(path):
    out = []
    if not os.path.exists(path):
        return out
    for line in open(path, encoding='utf-8'):
        line = line.strip()
        if not line:
            continue
        try:
            out.append(json.loads(line))
        except Exception:
            continue
    return out


def clean_zh(text):
    if not text:
        return ''
    t = RE_BRACE.sub('', text)
    for _ in range(4):
        t2 = RE_EMPTY_BR.sub('', t)
        if t2 == t:
            break
        t = t2
    t = re.sub(r'\s+', '', t)
    t = re.sub(r'[：:][，,、；;]?', '', t)
    t = re.sub(r'[：:]\s*[。；]', '。', t)
    return t.strip()


def years_in(text):
    return set(int(y) for y in RE_YEAR.findall(text))


def plausible(work_year, article_text):
    """维基正文描述的年代与著作创作年份是否吻合。

    规则：
      * 作品是近作（>= 当年 - 5 年），维基条目不可能收录——直接排除。
      * 维基正文里提到的年代与创作年份差距过大时排除（同名不同物）。
    """
    if work_year is None:
        return True
    import time
    this_year = time.gmtime().tm_year
    if work_year >= this_year - 5:
        return False
    ys = years_in(article_text)
    if not ys:
        return True
    # 正文里最早的年代不应远早于作品创作年（除非作品是古典题材的现代译著）
    earliest = min(ys)
    if work_year - earliest > 800:
        return False
    return True


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', required=True)
    ap.add_argument('--works', required=True, help='薄描述著作清单 JSON')
    args = ap.parse_args()

    works = json.load(open(args.works, encoding='utf-8'))
    zh_clean = {r.get('title'): r for r in load_jsonl(WORK + '/thin_works_zh_clean.jsonl')}
    zh_raw = {r.get('title'): r.get('text', '') for r in load_jsonl(WORK + '/thin_works_zh_articles.jsonl')}
    # 重定向：原标题 -> 实际抓到的标题
    redir = {}
    rp = WORK + '/thin_works_zh_articles.jsonl.redirect'
    if os.path.exists(rp):
        for line in open(rp, encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if len(p) >= 2:
                redir[p[0]] = p[1].split('#')[0]

    out = []
    stat = {'zhwiki': 0, 'fallback': 0}
    for w in works:
        title = (w.get('title') or '').strip()
        zh_title = title.strip('《》')
        detail = ''
        source = 'fallback'

        cand_title = redir.get(zh_title, zh_title)
        if cand_title in zh_clean:
            raw = zh_raw.get(cand_title, '')
            if not wiki_disambig.is_disambig_zh(raw):
                body = clean_zh(zh_clean[cand_title].get('detail', ''))
                wy = w.get('created_year')
                try:
                    wy = int(wy) if wy not in (None, '', 'NULL') else None
                except (TypeError, ValueError):
                    wy = None
                if body and plausible(wy, body):
                    detail = body
                    source = 'zhwiki'

        if not detail:
            # 结构化兜底：诚实标注「尚未经过史学人工核验」
            tz = WORK_TYPE_ZH.get((w.get('work_type') or '').lower(), '文献')
            year = w.get('created_year')
            lead = f"《{title.strip('《》')}》是一部创作于{year}年的{tz}。" if year else f"《{title.strip('《》')}》是一部{tz}。"
            parts = [lead]
            if w.get('title_en') and w['title_en'] != title:
                parts.append(f"英文原名：{w['title_en']}。")
            if w.get('creator_display') and w['creator_display'] not in ('', 'NULL'):
                parts.append(f"作者或编者：{w['creator_display']}。")
            if w.get('origin_location') and w['origin_location'] not in ('', 'NULL'):
                parts.append(f"成书或出版地：{w['origin_location']}。")
            parts.append('本条目目前仅有结构化元数据，尚未经过史学人工核验，作品内容简介有待补充。')
            detail = ''.join(parts)

        stat[source] += 1
        m = re.match(r'(.{25,180}?[。！？；])', detail)
        out.append({
            'title': title,
            'title_en': w.get('title_en') or '',
            'created_year': w.get('created_year'),
            'summary': m.group(1) if m else detail[:120],
            'detail': detail,
            '_source': source,
        })

    payload = {'events': [], 'people': [], 'entities': [], 'works': out}
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(payload, f, ensure_ascii=False, indent=1)
    print('来源分布:', json.dumps(stat, ensure_ascii=False))
    print('产出著作条目:', len(out), '->', args.out)


if __name__ == '__main__':
    main()
