<script setup lang="ts">
import { useHistoryStore } from '@/stores/history'
import { useRouter } from 'vue-router'
import { isUntranslated } from '@/utils/title'

const historyStore = useHistoryStore()
const router = useRouter()

function goToEvent(id: number) {
  router.push(`/event/${id}`)
}
</script>

<template>
  <div class="event-panel">
    <div class="panel-header">
      <h3 class="panel-title">
        <el-icon><Document /></el-icon>
        历史事件
      </h3>
      <span class="event-count">{{ historyStore.events.length }} 条</span>
    </div>

    <div v-if="historyStore.loading" class="loading">
      <el-icon class="is-loading"><Loading /></el-icon>
      <span>加载中...</span>
    </div>

    <div v-else-if="historyStore.events.length === 0" class="empty">
      <el-icon :size="48"><Warning /></el-icon>
      <p>该时期暂无记录的历史事件</p>
    </div>

    <div v-else class="event-list">
      <div
        v-for="event in historyStore.events"
        :key="event.id"
        class="event-card"
        @click="goToEvent(event.id)"
      >
        <div class="event-year">{{ event.year_display || formatYear(event.start_year, event.end_year) }}</div>
        <div class="event-title">
          {{ event.title }}
          <span v-if="isUntranslated(event.title)" class="event-lang-tag">待译</span>
        </div>
        <div v-if="event.location" class="event-location">
          <el-icon><Location /></el-icon>
          {{ event.location }}
        </div>
        <div v-if="event.summary" class="event-summary">{{ event.summary }}</div>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
function formatYear(start: number, end?: number): string {
  const fmt = (y: number) => y < 0 ? `前${Math.abs(y)}年` : `公元${y}年`
  if (end && end !== start) {
    return `${fmt(start)} - ${fmt(end)}`
  }
  return fmt(start)
}
</script>

<style scoped>
.event-panel {
  height: 100%;
  display: flex;
  flex-direction: column;
}

.panel-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16px;
  border-bottom: 1px solid var(--border-color);
}

.panel-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 16px;
  font-weight: 600;
  color: var(--text-primary);
}

.event-count {
  font-size: 12px;
  color: var(--text-muted);
  background: var(--bg-tertiary);
  padding: 2px 8px;
  border-radius: 10px;
}

.loading, .empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 40px 20px;
  color: var(--text-muted);
}

.empty p {
  font-size: 14px;
}

.event-list {
  flex: 1;
  overflow-y: auto;
  padding: 12px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.event-card {
  padding: 12px;
  background: var(--bg-card);
  border: 1px solid var(--border-color);
  border-radius: 8px;
  cursor: pointer;
  transition: all 0.2s;
}

.event-card:hover {
  border-color: var(--accent-primary);
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(212, 168, 83, 0.15);
}

.event-year {
  font-size: 12px;
  color: var(--accent-primary);
  font-weight: 600;
  margin-bottom: 4px;
}

.event-title {
  font-size: 15px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 6px;
}

.event-location {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  color: var(--accent-secondary);
  margin-bottom: 6px;
}

.event-lang-tag {
  display: inline-block;
  margin-left: 6px;
  padding: 1px 6px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 400;
  color: #b98900;
  background: rgba(255, 196, 0, 0.14);
  border: 1px solid rgba(255, 196, 0, 0.3);
  vertical-align: middle;
}

.event-summary {
  font-size: 13px;
  color: var(--text-secondary);
  line-height: 1.5;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
