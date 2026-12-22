#!/usr/bin/env python3
"""把 zhwiki 页面 wikitext 转成可读中文正文，并切分为 summary / detail。

注意：dump 中的 <text> 内容经过 XML 实体转义（<ref> 变成 &lt;ref&gt;），
必须先 unescape 再做标记清理，否则 ref/模板不会被清除。

用法: python3 wikitext_to_text.py <raw_jsonl> <out_jsonl>
"""
import html
import json
import re
import sys

RE_REF = re.compile(r'<ref[^>]*?/>|<ref[^>]*?>.*?</ref>', re.S | re.I)
RE_COMMENT = re.compile(r'<!--.*?-->', re.S)
RE_HTML_TAG = re.compile(r'<[^>]+>')
RE_MATH = re.compile(r'<math[^>]*>.*?</math>', re.S | re.I)
RE_TOC = re.compile(r'\{\{\s*(?:TOC|TOCright|目录|目錄)[^}]*\}\}', re.I)
RE_WS = re.compile(r'[ \t]+')
RE_NL = re.compile(r'\n{3,}')
RE_HEADING = re.compile(r'^\s*(={2,4})\s*(.+?)\s*\1\s*$', re.M)
RE_TABLE_ROW = re.compile(r'^\s*\|.*$', re.M)
RE_LIST = re.compile(r'^\s*[#*:;].*$', re.M)
RE_EFN = re.compile(r'\{\{efn[^}]*\}\}|\{\{efn\|[^}]*\}\}', re.I)
RE_FILE_PREFIX = re.compile(r'^\s*(?:File|Image|文件|档案|图像|圖像)\s*:', re.I)
RE_CAT_PREFIX = re.compile(r'^\s*(?:Category|分类|分類)\s*:', re.I)
# 语言变体标记 -{zh-hans:简;zh-hant:繁}-，剥掉后应取变体值，
# 这里直接整体删除（保留默认写法即可）。
# 变体标记常被粗斜体包裹（《'''-{zh-hant:...;zh-hans:...;}-'''》），所以允许外围有 ''' 或 ''。
RE_VARIANT = re.compile(
    r"(?:'{2,5})?-\{(?:[a-z-]+:[^;{}]*;?)+[a-z-]+:[^;{}]*;?\}-(?:'{2,5})?", re.I)
RE_VARIANT_PART = re.compile(r"(?:'{2,5})?-\{[^{}]*\}(?:'{2,5})?", re.I)


def replace_variant(t):
    """把语言变体标记 -{zh-hans:简;zh-hant:繁}- 换成简体变体值。

    直接整体删除会把书名变成空的（《》），所以优先取 zh-hans / zh-cn，
    没有则退回 zh / 原文，最后才整体删除。
    """
    def rep(m):
        body = m.group(0)
        inner = re.search(r'-\{(.*?)\}', body, re.S)
        if not inner:
            return ''
        parts = inner.group(1).split(';')
        val = None
        for lang in ('zh-hans', 'zh-cn', 'zh', 'zh-sg'):
            for p in parts:
                if p.strip().lower().startswith(lang + ':'):
                    v = p.split(':', 1)[1].strip()
                    if v:
                        val = v
                        break
            if val:
                break
        if val is None:
            return ''
        # 保留外围的粗斜体标记
        pre = body[:body.index('-{')]
        post = body[body.index('}-') + 2:] if '}-' in body else body[body.rindex('}') + 1:]
        return pre + val + post

    return RE_VARIANT.sub(rep, t)


def strip_braces(t):
    """剥离所有 {{...}} 模板（括号配平扫描，支持嵌套）。

    早期版本用正则反复剥最内层，遇到 {{Infobox country|{{lang|...}}}} 这类
    嵌套模板会残留 {{Infoboxcountry}} 开头的壳，94/386 条正文被污染。
    配平扫描能把整棵模板树一次性剥掉。
    """
    out = []
    i = 0
    n = len(t)
    while i < n:
        if t.startswith('{{', i):
            depth = 0
            j = i
            while j < n:
                if t.startswith('{{', j):
                    depth += 1
                    j += 2
                    continue
                if t.startswith('}}', j):
                    depth -= 1
                    j += 2
                    if depth == 0:
                        break
                    continue
                j += 1
            if depth != 0:            # 未配平，剩余当普通文本
                out.append(t[i:])
                break
            i = j
            continue
        out.append(t[i])
        i += 1
    return ''.join(out)


def strip_tables(t):
    """剥离维基表格 {| ... |}。

    表格起始标记是 {| 而不是 {{，模板剥离器不认它，会在正文里留下
    「{|class="wikitable"!排名!都会区名稱」这样的碎片（实测 45 条正文受影响）。
    这里按配平扫描把整张表连带其中的行一起去掉。
    """
    out = []
    i = 0
    n = len(t)
    while i < n:
        if t.startswith('{|', i):
            j = t.find('|}', i)
            if j == -1:
                out.append(t[i:])
                break
            i = j + 2
            continue
        out.append(t[i])
        i += 1
    return ''.join(out)


def remove_links_with_prefix(text, prefix_re):
    """删除 [[Prefix:...]] 链接。

    MediaWiki 链接内可嵌套 [[...]]，正则无法配平，因此手工扫描方括号深度。
    """
    out = []
    i = 0
    n = len(text)
    while i < n:
        if text.startswith('[[', i):
            # 找到匹配的 ]]（考虑嵌套）
            depth = 1
            j = i + 2
            while j < n and depth:
                if text.startswith('[[', j):
                    depth += 1
                    j += 2
                elif text.startswith(']]', j):
                    depth -= 1
                    j += 2
                else:
                    j += 1
            inner = text[i + 2:j - 2] if depth == 0 else text[i + 2:]
            if prefix_re.match(inner):
                i = j
                continue
            out.append(text[i:j])
            i = j
        else:
            out.append(text[i])
            i += 1
    return ''.join(out)


def clean(text):
    if not text:
        return ''
    t = html.unescape(text)          # 先反转义：&lt;ref&gt; -> <ref>
    t = RE_COMMENT.sub('', t)
    t = RE_MATH.sub('', t)
    t = RE_TOC.sub('', t)
    t = remove_links_with_prefix(t, RE_FILE_PREFIX)
    t = remove_links_with_prefix(t, RE_CAT_PREFIX)
    t = RE_EFN.sub('', t)
    t = RE_REF.sub('', t)
    # 语言变体标记 -{zh-hans:...}- ：整体删除，否则会残留单边花括号
    t = replace_variant(t)
    t = RE_VARIANT_PART.sub('', t)
    t = strip_braces(t)
    # 源文里存在破损模板（{{ 与 }} 不配对），配平扫描会把它当普通文本留下。
    # 这里再清一遍残留的模板壳与孤立花括号。
    t = re.sub(r'\{\{[^{}]{0,80}\}\}', '', t)
    t = re.sub(r'\{\{|\}\}', '', t)
    t = RE_HTML_TAG.sub('', t)
    t = strip_tables(t)
    t = RE_TABLE_ROW.sub('', t)
    t = RE_LIST.sub('', t)
    # 内部链接
    t = re.sub(r'\[\[[^\]|]*\|([^\]]*)\]\]', r'\1', t)
    t = re.sub(r'\[\[([^\]]*)\]\]', r'\1', t)
    # 粗斜体
    t = re.sub(r"'{2,5}", '', t)
    # 外部链接
    t = re.sub(r'\[https?://\S+\s+([^\]]*)\]', r'\1', t)
    t = re.sub(r'\[https?://\S+\]', '', t)
    # 二次反转义（模板内残留的实体）
    t = html.unescape(t)
    t = RE_WS.sub(' ', t)
    t = RE_NL.sub('\n\n', t)
    lines = [ln.strip() for ln in t.split('\n')]
    return '\n'.join(ln for ln in lines if ln)


def split_sections(wikitext):
    body = re.sub(r'^<text[^>]*>\s*', '', wikitext)
    body = re.sub(r'\s*</text>\s*$', '', body)
    body = html.unescape(body)
    # 先剥模板再切分标题：标题行里常嵌模板（如 "=== 宗教{{anchor|宗教}}==="），
    # 不先剥会让标题残留 {{...}} 壳，且被当成正文的一部分。
    body = replace_variant(body)
    body = RE_VARIANT_PART.sub('', body)
    body = strip_braces(body)
    parts = RE_HEADING.split(body)
    sections = []
    if parts and parts[0].strip():
        sections.append(('', parts[0]))
    # re.split 有 2 个捕获组 (标记, 标题)，结果形如
    # [pre, marks1, title1, body1, marks2, title2, body2, ...]
    i = 1
    while i + 2 < len(parts) + 1 and i + 1 < len(parts):
        title = parts[i + 1].strip()
        content = parts[i + 2] if i + 2 < len(parts) else ''
        sections.append((title, content))
        i += 3
    return sections


SKIP_SECTION = re.compile(
    r'^(参见|參見|参考|參考|注释|註釋|注解|外部链接|外部連結|延伸阅读|延伸閱讀|相关条目|相關條目|'
    r'参考文献|參考文獻|參考資料|脚注|腳註|来源|來源|扩展阅读|延伸參考|扩展|擴充|注解及注释|'
    r'Sources?|References?|Notes?|Further reading|External links|See also|Bibliography|'
    r'Citations?|Footnotes?|Notes and references)\s*$', re.I)


def build(wikitext):
    sections = split_sections(wikitext)
    out = []
    lead = ''
    for title, content in sections:
        if SKIP_SECTION.match(title or ''):
            continue
        txt = clean(content)
        if not txt:
            continue
        if not title and not lead:
            lead = txt
            out.append(('', txt))
        else:
            out.append((title, txt))
    return lead, out


def summarize(lead, sections):
    flat_lead = re.sub(r'\s+', '', lead).strip()
    # 外语音译模板 {{lang|xx|...}} 剥除后会留下空壳（如「埃拉特（，；）是…」），
    # 这里清掉空括号与只含分隔符的括号。
    flat_lead = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', flat_lead)
    m = re.match(r'(.{25,220}?[。！？；])', flat_lead)
    summary = (m.group(1) if m else flat_lead[:200]).strip()

    parts = [flat_lead] if flat_lead else []
    for title, txt in sections:
        if title == '':
            continue
        t = re.sub(r'\s+', '', txt)
        t = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', t)
        if len(t) < 20:
            continue
        parts.append(f'{title}：{t}')
    detail = ''.join(parts).strip()
    # 段落之间若只靠空括号分隔，会出现「（）正文」这类断裂
    detail = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', detail)
    if len(detail) > 1500:
        detail = detail[:1500].rstrip('，、,；; ') + '。'
    return summary, detail


def main():
    src, dst = sys.argv[1], sys.argv[2]
    n = short = 0
    with open(src, encoding='utf-8') as fi, open(dst, 'a', encoding='utf-8') as fo:
        for line in fi:
            line = line.strip()
            if not line:
                continue
            try:
                rec = json.loads(line)
            except Exception:
                continue
            lead, sections = build(rec.get('text', ''))
            summary, detail = summarize(lead, sections)
            if len(detail) < 40:
                short += 1
                continue
            fo.write(json.dumps({
                'title': rec.get('title', ''),
                'summary': summary,
                'detail': detail,
            }, ensure_ascii=False) + '\n')
            n += 1
            if n % 200 == 0:
                fo.flush()
                print(f'  converted {n} (skipped short {short})', flush=True)
    print(f'done converted={n} short_skipped={short}', flush=True)


if __name__ == '__main__':
    main()
