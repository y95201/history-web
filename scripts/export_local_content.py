#!/usr/bin/env python3
"""导出本地库四张历史表的全部正文，作为部署载荷的基线。

为什么要全量导出而不只是缺口：
线上库与本地库是不同快照，线上缺的不只是本地也缺的字段——本地已补好的
内容（首轮回填、结构化字段等）线上同样没有。全量导出 + QID 匹配可以保证
线上拿到本地已有的全部内容。

用法:
  python3 scripts/export_local_content.py
输出: $ENRICH_WORK/local_content.json
  {events: [...], people: [...], entities: [...], works: [...]}
"""
import json
import os
import subprocess
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

PHP = r'''<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$W = getenv('ENRICH_WORK');
$out = [];
$specs = [
  ['events',   'historical_events',  ['id','external_id','title','title_en','summary','detail']],
  ['people',   'historical_people',  ['id','external_id','name','name_en','summary','biography']],
  ['entities', 'political_entities', ['id','external_id','name','name_en','description']],
  ['works',    'historical_works',   ['id','title','title_en','created_year','description']],
];
foreach ($specs as $s) {
  [$kind, $table, $cols] = $s;
  $rows = \DB::table($table)->get($cols);
  $out[$kind] = [];
  foreach ($rows as $r) {
    $e = [];
    foreach ($cols as $c) { $e[$c] = $r->$c; }
    $out[$kind][] = $e;
  }
}
file_put_contents($W . '/local_content.json', json_encode($out, JSON_UNESCAPED_UNICODE));
echo 'exported: ';
foreach ($out as $k => $v) { echo $k . '=' . count($v) . ' '; }
echo PHP_EOL;
'''


def main():
    env = dict(os.environ)
    env['ENRICH_WORK'] = WORK
    script = os.path.join(ROOT, 'scripts', '_export_local_content.php')
    with open(script, 'w', encoding='utf-8') as f:
        f.write(PHP)
    try:
        r = subprocess.run(['php', script], cwd=ROOT, env=env,
                           capture_output=True, text=True)
        print((r.stdout or '').strip() or (r.stderr or '').strip()[-800:])
    finally:
        os.remove(script)

    path = os.path.join(WORK, 'local_content.json')
    if not os.path.exists(path):
        print('导出失败', file=sys.stderr)
        return 1
    d = json.load(open(path, encoding='utf-8'))
    for k, v in d.items():
        n = sum(1 for r in v if (r.get('detail') or r.get('biography') or r.get('description')))
        print(f'{k}: {len(v)} 条, 其中有正文 {n}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
