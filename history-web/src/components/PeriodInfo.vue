<script setup lang="ts">
import { useHistoryStore } from '@/stores/history'

const historyStore = useHistoryStore()
</script>

<template>
  <div class="period-info">
    <!-- 当前年份 -->
    <div class="year-section">
      <div class="year-big">{{ historyStore.currentYearDisplay }}</div>
    </div>

    <!-- 历史时期 -->
    <div v-if="historyStore.currentPeriod" class="period-section">
      <h4 class="section-title">
        <el-icon><Clock /></el-icon>
        历史时期
      </h4>
      <div class="period-name">{{ historyStore.currentPeriod.name }}</div>
      <div class="period-desc">{{ historyStore.currentPeriod.description }}</div>
      <div class="period-range">
        {{ formatYear(historyStore.currentPeriod.start_year) }} - {{ formatYear(historyStore.currentPeriod.end_year) }}
      </div>
    </div>

    <!-- 相关文明/地区 -->
    <div class="regions-section">
      <h4 class="section-title">
        <el-icon><MapLocation /></el-icon>
        主要文明与地区
      </h4>
      <div class="region-list">
        <div
          v-for="region in historyStore.regions"
          :key="region.id"
          class="region-item"
          :class="{ active: historyStore.selectedRegion?.id === region.id }"
          @click="historyStore.selectRegion(historyStore.selectedRegion?.id === region.id ? null : region)"
        >
          <div class="region-name">{{ region.name }}</div>
          <div class="region-civ">{{ region.civilization }}</div>
        </div>
      </div>
    </div>

    <!-- 快捷提示 -->
    <div class="tips-section">
      <h4 class="section-title">
        <el-icon><InfoFilled /></el-icon>
        探索提示
      </h4>
      <ul class="tips-list">
        <li>拖动时间轴切换历史年份</li>
        <li>旋转/缩放地球探索不同地区</li>
        <li>点击金色标记查看历史事件</li>
        <li>切换到 Mock 模式可查看演示数据</li>
      </ul>
    </div>

    <!-- 调试信息 -->
    <div class="debug-section">
      <el-switch
        :model-value="historyStore.mockMode"
        active-text="Mock 数据"
        inactive-text="真实 API"
        size="small"
        @change="historyStore.setMockMode"
      />
    </div>
  </div>
</template>

<script lang="ts">
function formatYear(y: number): string {
  return y < 0 ? `前${Math.abs(y)}` : `公元${y}`
}
</script>

<style scoped>
.period-info {
  padding: 20px;
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.year-section {
  text-align: center;
  padding: 20px;
  background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-tertiary) 100%);
  border-radius: 12px;
  border: 1px solid var(--border-color);
}

.year-big {
  font-size: 24px;
  font-weight: 700;
  color: var(--accent-primary);
  letter-spacing: 1px;
}

.section-title {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
  margin-bottom: 12px;
  text-transform: uppercase;
  letter-spacing: 1px;
}

.period-section {
  padding: 16px;
  background: var(--bg-card);
  border-radius: 8px;
  border: 1px solid var(--border-color);
}

.period-name {
  font-size: 18px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 6px;
}

.period-desc {
  font-size: 13px;
  color: var(--text-secondary);
  margin-bottom: 8px;
}

.period-range {
  font-size: 12px;
  color: var(--accent-secondary);
}

.region-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.region-item {
  padding: 10px 12px;
  background: var(--bg-card);
  border: 1px solid var(--border-color);
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.2s;
}

.region-item:hover {
  border-color: var(--accent-secondary);
}

.region-item.active {
  border-color: var(--accent-primary);
  background: rgba(212, 168, 83, 0.1);
}

.region-name {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-primary);
}

.region-civ {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 2px;
}

.tips-section {
  padding: 16px;
  background: var(--bg-card);
  border-radius: 8px;
  border: 1px dashed var(--border-color);
}

.tips-list {
  list-style: none;
  padding: 0;
}

.tips-list li {
  font-size: 12px;
  color: var(--text-secondary);
  line-height: 1.8;
  padding-left: 12px;
  position: relative;
}

.tips-list li::before {
  content: '•';
  position: absolute;
  left: 0;
  color: var(--accent-primary);
}

.debug-section {
  padding-top: 12px;
  border-top: 1px solid var(--border-color);
}
</style>
