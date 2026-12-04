<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useHistoryStore } from '@/stores/history'

const historyStore = useHistoryStore()

// 时间轴范围：公元前 1000 年到公元 2000 年
const MIN_YEAR = -1000
const MAX_YEAR = 2000
const RANGE = MAX_YEAR - MIN_YEAR

// 拖动态
const isDragging = ref(false)
const timelineRef = ref<HTMLDivElement | null>(null)

// 前/后切换按钮的可用状态
const hasPrevYear = computed(() => {
  const smaller = historyStore.availableYears.filter(
    (y) => y < historyStore.currentYear,
  )
  return smaller.length > 0
})
const hasNextYear = computed(() => {
  const larger = historyStore.availableYears.filter(
    (y) => y > historyStore.currentYear,
  )
  return larger.length > 0
})

/** 年份转百分比位置 */
function yearToPercent(year: number): number {
  return ((year - MIN_YEAR) / RANGE) * 100
}

/** 百分比位置转年份 */
function percentToYear(percent: number): number {
  const year = Math.round(MIN_YEAR + (percent / 100) * RANGE)
  // 修正公元 0 年不存在的问题
  if (year === 0) return 1
  return year
}

/** 当前年份在时间轴上的百分比 */
const currentPercent = computed(() => yearToPercent(historyStore.currentYear))

/** 格式化年份显示 */
function formatYearDisplay(year: number): string {
  if (year < 0) return `前 ${Math.abs(year)}`
  return `${year}`
}

/** 计算标记年份的位置 */
function getMarkerPercent(year: number): number {
  return yearToPercent(year)
}

/** 点击时间轴跳转 */
function onTimelineClick(e: MouseEvent) {
  if (!timelineRef.value) return
  const rect = timelineRef.value.getBoundingClientRect()
  const percent = ((e.clientX - rect.left) / rect.width) * 100
  const year = percentToYear(Math.max(0, Math.min(100, percent)))
  historyStore.setYear(year)
}

/** 开始拖动 */
function onStartDrag(e: MouseEvent) {
  isDragging.value = true
  updateYearFromMouse(e)
  document.addEventListener('mousemove', onDrag)
  document.addEventListener('mouseup', onEndDrag)
}

function onDrag(e: MouseEvent) {
  if (!isDragging.value) return
  updateYearFromMouse(e)
}

function onEndDrag() {
  isDragging.value = false
  document.removeEventListener('mousemove', onDrag)
  document.removeEventListener('mouseup', onEndDrag)
}

function updateYearFromMouse(e: MouseEvent) {
  if (!timelineRef.value) return
  const rect = timelineRef.value.getBoundingClientRect()
  const percent = ((e.clientX - rect.left) / rect.width) * 100
  const year = percentToYear(Math.max(0, Math.min(100, percent)))
  historyStore.setYear(year)
}

/** 点击预设年份按钮 */
function goToYear(year: number) {
  historyStore.setYear(year)
}

/** 时间刻度（每 200 年一个主刻度） */
const tickMarks = computed(() => {
  const marks: { year: number; label: string; isMajor: boolean }[] = []
  for (let y = MIN_YEAR; y <= MAX_YEAR; y += 100) {
    if (y === 0) continue // 跳过公元 0 年
    marks.push({
      year: y,
      label: formatYearDisplay(y),
      isMajor: y % 500 === 0,
    })
  }
  return marks
})

/** 监听年份变化，限制在有效范围内 */
watch(
  () => historyStore.currentYear,
  (val) => {
    if (val < MIN_YEAR) historyStore.currentYear = MIN_YEAR
    if (val > MAX_YEAR) historyStore.currentYear = MAX_YEAR
  },
)
</script>

<template>
  <div class="timeline-wrapper">
    <!-- 顶部控制栏 -->
    <div class="top-bar">
      <!-- 预设年份快捷按钮 -->
      <div class="preset-years">
        <button
          v-for="y in historyStore.availableYears"
          :key="y"
          class="year-btn"
          :class="{ active: historyStore.currentYear === y }"
          @click="goToYear(y)"
        >
          {{ y < 0 ? `前${Math.abs(y)}` : y }}
        </button>
      </div>

      <!-- 年份显示 + 前后切换 -->
      <div class="year-display">
        <button class="nav-btn" @click="historyStore.prevYear()" :disabled="!hasPrevYear" title="上一个年份">
          <el-icon><ArrowLeft /></el-icon>
        </button>
        <span class="year-label">{{ historyStore.currentYearDisplay }}</span>
        <button class="nav-btn" @click="historyStore.nextYear()" :disabled="!hasNextYear" title="下一个年份">
          <el-icon><ArrowRight /></el-icon>
        </button>
      </div>
    </div>

    <!-- 时间轴主体 -->
    <div
      ref="timelineRef"
      class="timeline-track"
      @click="onTimelineClick"
    >
      <!-- 刻度线 -->
      <div class="ticks">
        <div
          v-for="tick in tickMarks"
          :key="tick.year"
          class="tick"
          :class="{ major: tick.isMajor }"
          :style="{ left: getMarkerPercent(tick.year) + '%' }"
        >
          <span class="tick-label">{{ tick.label }}</span>
        </div>
      </div>

      <!-- 当前年份指示器 -->
      <div
        class="year-indicator"
        :style="{ left: currentPercent + '%' }"
        @mousedown.stop="onStartDrag"
      >
        <div class="indicator-line"></div>
        <div class="indicator-handle"></div>
      </div>

      <!-- 事件标记（小型） -->
      <template v-for="event in historyStore.events" :key="event.id">
        <div
          class="event-dot"
          :style="{ left: getMarkerPercent(event.start_year) + '%' }"
          :title="event.title"
        ></div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.timeline-wrapper {
  height: 100%;
  padding: 10px 24px 12px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.preset-years {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.year-btn {
  padding: 4px 12px;
  background: var(--bg-tertiary);
  border: 1px solid var(--border-color);
  border-radius: 4px;
  color: var(--text-secondary);
  font-size: 13px;
  cursor: pointer;
  transition: all 0.2s;
}

.year-btn:hover {
  background: var(--border-color);
  color: var(--text-primary);
}

.year-btn.active {
  background: var(--accent-primary);
  border-color: var(--accent-primary);
  color: var(--bg-primary);
}

.year-display {
  display: flex;
  align-items: center;
  gap: 8px;
}

.nav-btn {
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-tertiary);
  border: 1px solid var(--border-color);
  border-radius: 6px;
  color: var(--text-secondary);
  cursor: pointer;
  transition: all 0.15s;
}
.nav-btn:hover:not(:disabled) {
  background: var(--border-color);
  color: var(--text-primary);
}
.nav-btn:disabled {
  opacity: 0.3;
  cursor: not-allowed;
}

.year-label {
  font-size: 16px;
  font-weight: 600;
  color: var(--accent-primary);
  letter-spacing: 0.5px;
  min-width: 130px;
  text-align: center;
}

.timeline-track {
  flex: 1;
  position: relative;
  background: var(--bg-tertiary);
  border-radius: 8px;
  cursor: pointer;
  min-height: 28px;
}

.ticks {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
}

.tick {
  position: absolute;
  top: 0;
  bottom: 0;
  width: 1px;
  background: var(--border-color);
  transform: translateX(-50%);
}

.tick.major {
  background: var(--text-muted);
  width: 2px;
}

.tick-label {
  position: absolute;
  top: 2px;
  left: 50%;
  transform: translateX(-50%);
  font-size: 10px;
  color: var(--text-muted);
  white-space: nowrap;
}

.year-indicator {
  position: absolute;
  top: -2px;
  bottom: -2px;
  width: 2px;
  transform: translateX(-50%);
  cursor: grab;
  z-index: 10;
}

.year-indicator:active {
  cursor: grabbing;
}

.indicator-line {
  position: absolute;
  top: 0;
  left: 0;
  width: 2px;
  height: 100%;
  background: var(--accent-primary);
  box-shadow: 0 0 8px var(--accent-primary);
}

.indicator-handle {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 14px;
  height: 14px;
  background: var(--accent-primary);
  border: 2px solid var(--bg-primary);
  border-radius: 50%;
  transform: translate(-50%, -50%);
  box-shadow: 0 0 12px var(--accent-primary);
}

.event-dot {
  position: absolute;
  bottom: 4px;
  width: 5px;
  height: 5px;
  background: var(--accent-secondary);
  border-radius: 50%;
  transform: translateX(-50%);
  cursor: pointer;
  opacity: 0.8;
}

.event-dot:hover {
  background: var(--accent-primary);
  transform: translateX(-50%) scale(1.5);
}
</style>
