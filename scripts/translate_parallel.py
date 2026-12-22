#!/usr/bin/env python3
"""并行分片跑离线英中翻译，最后合并。

用法: python3 scripts/translate_parallel.py --in X.jsonl --out Y.jsonl --workers 6
"""
import argparse
import glob
import json
import os
import subprocess
import sys
import time

HERE = os.path.dirname(os.path.abspath(__file__))
MODEL = os.path.expanduser('~/.cache/argos-models/translate-en_zh-1_9')


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--in', dest='inp', required=True)
    ap.add_argument('--out', dest='out', required=True)
    ap.add_argument('--workers', type=int, default=6)
    ap.add_argument('--batch', type=int, default=8)
    ap.add_argument('--max-batch-tokens', type=int, default=2048)
    ap.add_argument('--intra-threads', type=int, default=1,
                    help='每进程内线程数，默认 1（避免多进程超订 CPU）')
    ap.add_argument('--device', default='cpu')
    ap.add_argument('--beam', type=int, default=1)
    ap.add_argument('--max-decoding-length', type=int, default=640)
    args = ap.parse_args()

    tmpdir = args.out + '.parts'
    os.makedirs(tmpdir, exist_ok=True)

    procs = []
    t0 = time.time()
    for i in range(args.workers):
        cmd = [sys.executable, os.path.join(HERE, 'translate_ct2.py'),
               '--model', MODEL, '--in', args.inp, '--out', args.out,
               '--shard', str(i), '--of-shards', str(args.workers),
               '--out-dir', tmpdir, '--resume',
               '--batch', str(args.batch),
               '--max-batch-tokens', str(args.max_batch_tokens),
               '--intra-threads', str(args.intra_threads),
               '--device', args.device,
               '--beam', str(args.beam),
               '--max-decoding-length', str(args.max_decoding_length)]
        procs.append((i, subprocess.Popen(cmd, stdout=subprocess.DEVNULL,
                                          stderr=subprocess.DEVNULL)))
    for i, p in procs:
        rc = p.wait()
        print(f'  shard {i} rc={rc} ({time.time()-t0:.0f}s)', flush=True)

    n = 0
    seen = set()
    merged = {}
    sources = [args.out] + sorted(glob.glob(os.path.join(tmpdir, 'part-*.jsonl')))
    for part in sources:
        if not os.path.exists(part):
            continue
        for line in open(part, encoding='utf-8'):
            line = line.strip()
            if not line:
                continue
            try:
                rec = json.loads(line)
            except Exception:
                continue
            rid = rec.get('id')
            if rid in seen:
                continue
            seen.add(rid)
            merged[rid] = line
    with open(args.out, 'w', encoding='utf-8') as fo:
        for line in merged.values():
            fo.write(line + '\n')
            n += 1
    print(f'merged {n} -> {args.out} in {time.time()-t0:.0f}s', flush=True)


if __name__ == '__main__':
    main()
