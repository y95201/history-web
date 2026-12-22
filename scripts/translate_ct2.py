#!/usr/bin/env python3
"""用 ctranslate2 + sentencepiece 直接跑 argos 的英中 OPUS-MT 模型（不依赖 argos 包/torch）。

模型目录结构（.argosmodel 解压后）:
  translate-en_zh-1_9/
    model/model.bin, model/config.json, model/shared_vocabulary.json
    sentencepiece.model

用法:
  python3 translate_ct2.py --model /tmp/argos_model/translate-en_zh-1_9 \
      --in /tmp/en_texts.jsonl --out /tmp/zh_texts.jsonl
输入 jsonl: {"id": "...", "text": "..."}
输出 jsonl: {"id": "...", "zh": "..."}
"""
import argparse
import json
import os
import re
import sys
import time

import ctranslate2
import sentencepiece as spm
WORK = os.environ.get('ENRICH_WORK', '/tmp')

# OPUS-MT 输出偏半角标点，转成中文习惯
_PUNCT = {
    ',': '，', '.': '。', ';': '；', ':': '：', '?': '？', '!': '！',
    '(': '（', ')': '）',
}


def fix_punct(t):
    """把 ASCII 标点换成中文标点（数字/英文缩写内的点除外）。"""
    t = t.replace('▁', '')       # sentencepiece 空格标记残留
    t = t.replace('▁', ' ')
    out = []
    n = len(t)
    for i, ch in enumerate(t):
        if ch == '.':
            # 小数点、缩写、版本号：前后都是数字/字母则保留
            prev_c = t[i - 1] if i > 0 else ''
            next_c = t[i + 1] if i + 1 < n else ''
            if (prev_c.isdigit() and next_c.isdigit()) or (prev_c.isalpha() and next_c.isalpha() and len(prev_c) <= 1):
                out.append(ch)
            else:
                out.append('。')
        elif ch in _PUNCT:
            out.append(_PUNCT[ch])
        else:
            out.append(ch)
    s = ''.join(out)
    # 去掉多余空格（中文标点前后）
    s = re.sub(r'\s*([，。；：？！）])\s*', r'\1', s)
    s = re.sub(r'\s*（\s*', '（', s)
    s = re.sub(r'(?<![一-鿿])\s+', ' ', s)
    s = re.sub(r'\s{2,}', ' ', s)
    return s.strip()


# 常见繁体残留 -> 简体（只覆盖高频，避免引入生僻字）
_T2S = {
    '英語': '英语', '戰': '战', '爭': '争', '軍': '军', '師': '师', '國': '国',
    '際': '际', '會': '会', '議': '议', '黨': '党', '義': '义', '學': '学',
    '歷': '历', '史': '史', '島': '岛', '灣': '湾', '陸': '陆', '陣': '阵',
    '營': '营', '擊': '击', '敗': '败', '勝': '胜', '綏': '绥', '術': '术',
}


def fix_t2s(t):
    for a, b in _T2S.items():
        t = t.replace(a, b)
    return t


_RE_BROKEN_COMMA = re.compile(r'[，,、]{6,}')
_RE_BROKEN_PUNCT = re.compile(r'^[\s，,。、；;：:！!？?（）()\[\]]*$')


def _is_broken(text: str) -> bool:
    """判断译文是否是模型崩坏产物（整串逗号/纯标点）。

    实测：输入含「(, , )」这类剥模板残留时，OPUS-MT 会吐出上百个逗号。
    这类译文必须丢弃，否则会写进详情页。
    """
    if not text:
        return False
    if _RE_BROKEN_COMMA.search(text):
        return True
    if len(text) > 20 and _RE_BROKEN_PUNCT.match(text):
        return True
    return False


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--model', required=True)
    ap.add_argument('--in', dest='inp', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--batch', type=int, default=16)
    ap.add_argument('--max-batch-tokens', type=int, default=4096)
    ap.add_argument('--device', default='mps')
    ap.add_argument('--compute-type', default='int8')
    ap.add_argument('--beam', type=int, default=1,
                    help='beam 宽度。MPS 上 beam>=2 会退化为极慢路径，1 反而最快')
    ap.add_argument('--max-decoding-length', type=int, default=640)
    ap.add_argument('--limit', type=int, default=0)
    ap.add_argument('--resume', action='store_true')
    ap.add_argument('--shard', type=int, default=0, help='分片编号（0 表示不分片）')
    ap.add_argument('--of-shards', type=int, default=1, help='分片总数')
    ap.add_argument('--out-dir', default='', help='分片模式下的输出目录')
    ap.add_argument('--intra-threads', type=int, default=0,
                    help='单进程内线程数；0=自动(吃满所有核)。多进程并行时应设 1')
    args = ap.parse_args()

    if args.shard and args.of_shards > 1:
        args.out = os.path.join(args.out_dir or os.path.dirname(args.out),
                                f'part-{args.shard:02d}.jsonl')

    model_dir = os.path.join(args.model, 'model')
    sp_path = os.path.join(args.model, 'sentencepiece.model')
    sp = spm.SentencePieceProcessor(model_file=sp_path)

    translator = ctranslate2.Translator(model_dir, device=args.device,
                                        compute_type=args.compute_type,
                                        intra_threads=args.intra_threads)
    print(f'model loaded device={args.device} type={args.compute_type} '
          f'intra_threads={args.intra_threads or "auto"}', flush=True)

    done = set()
    if args.resume and os.path.exists(args.out):
        for line in open(args.out, encoding='utf-8'):
            try:
                done.add(json.loads(line)['id'])
            except Exception:
                pass
        print(f'resume: {len(done)} already done', flush=True)

    out = open(args.out, 'a', encoding='utf-8')
    buf = []
    n = 0
    t0 = time.time()

    def flush(items):
        nonlocal n
        if not items:
            return
        # sentencepiece 编码：加 </s> 作为 BOS
        srcs = [sp.encode(it[1], out_type=str) for it in items]
        srcs = [['</s>'] + s for s in srcs]
        results = translator.translate_batch(
            srcs, beam_size=args.beam, max_batch_size=args.batch,
            max_decoding_length=args.max_decoding_length,
            replace_unknowns=True,
        )
        for (rid, _), res in zip(items, results):
            hyp = sp.decode(res.hypotheses[0]).strip()
            hyp = fix_t2s(fix_punct(hyp))
            # 输出守卫：模型遇到异常输入（如残留的「(, , )」空括号）时会
            # 吐出整串逗号。这类译文必须判失败，不能写进结果文件。
            if _is_broken(hyp):
                print(f'  broken output, dropped: {rid}', flush=True)
                hyp = ''
            out.write(json.dumps({'id': rid, 'zh': hyp}, ensure_ascii=False) + '\n')
            n += 1
        out.flush()

    with open(args.inp, encoding='utf-8') as f:
        for idx, line in enumerate(f):
            line = line.strip()
            if not line:
                continue
            if args.shard and args.of_shards > 1 and (idx % args.of_shards) != args.shard:
                continue
            try:
                rec = json.loads(line)
            except Exception:
                continue
            rid = rec.get('id', '')
            if rid in done:
                continue
            text = (rec.get('text') or '').strip()
            if len(text) < 10:
                continue
            buf.append((rid, text))
            if len(buf) >= args.batch:
                flush(buf)
                buf = []
                if n % 200 < args.batch:
                    el = time.time() - t0
                    print(f'  translated {n} {el:.0f}s ({n/max(el,1):.2f}/s)', flush=True)
            if args.limit and n >= args.limit:
                break
    flush(buf)
    out.close()
    print(f'done translated={n} in {time.time()-t0:.0f}s', flush=True)


if __name__ == '__main__':
    main()
