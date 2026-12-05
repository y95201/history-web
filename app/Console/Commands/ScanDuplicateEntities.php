<?php

namespace App\Console\Commands;

use App\Models\Data\MergeCandidate;
use App\Models\History\HistoricalPerson;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ScanDuplicateEntities extends Command
{
    protected $signature = 'history:dedupe:scan {--limit=200 : 每个实体类型最多扫描多少组}';

    protected $description = '扫描同名/近名实体，生成待合并队列（不自动合并）';

    public function handle(): int
    {
        $limit = max(1, min((int) $this->option('limit'), 2000));
        $created = 0;

        // 人物：同名且生年接近或缺失
        $groups = DB::table('historical_people')
            ->select('name', DB::raw('COUNT(*) c'))
            ->whereNull('deleted_at')
            ->whereNotNull('name')
            ->groupBy('name')->havingRaw('COUNT(*) > 1')
            ->limit($limit)->get();

        foreach ($groups as $group) {
            $people = HistoricalPerson::where('name', $group->name)->whereNull('deleted_at')
                ->orderBy('id')->get();
            $first = $people->first();
            foreach ($people->skip(1) as $other) {
                $sameBirth = $first->birth_year && $other->birth_year && (int) $first->birth_year === (int) $other->birth_year;
                $score = $sameBirth ? 88 : 55;
                $reason = $sameBirth
                    ? '同名且出生年份一致，可能为同一人物的重复记录'
                    : '同名但出生年份不一致或缺失，需人工核验';

                $existing = MergeCandidate::where('entity_type', 'person')
                    ->where('primary_entity_id', $first->id)
                    ->where('candidate_entity_id', $other->id)->exists();
                if (!$existing) {
                    MergeCandidate::create([
                        'entity_type' => 'person',
                        'primary_entity_id' => $first->id,
                        'candidate_entity_id' => $other->id,
                        'score' => $score,
                        'reason' => $reason,
                        'status' => 'pending',
                    ]);
                    $created++;
                }
            }
        }

        $this->info("待合并队列扫描完成：新增 {$created} 条，等待人工审核。");

        return self::SUCCESS;
    }
}
