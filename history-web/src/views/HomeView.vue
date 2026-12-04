<script setup lang="ts">
import { onMounted, watch, ref } from 'vue'
import { useHistoryStore } from '@/stores/history'
import Globe3D from '@/components/Globe3D.vue'
import TimeTimeline from '@/components/TimeTimeline.vue'
import EventPanel from '@/components/EventPanel.vue'
import AppHeader from '@/components/AppHeader.vue'
import PeriodInfo from '@/components/PeriodInfo.vue'

const historyStore = useHistoryStore()

// 地球组件引用
const globeRef = ref<InstanceType<typeof Globe3D> | null>(null)

onMounted(async () => {
  // 初始化加载所有历史数据
  await historyStore.init()
})

// 监听年份变化，通知地球组件更新标记
watch(
  () => historyStore.currentYear,
  () => {
    // 事件数据已经通过 store 的 setYear 自动加载
    // 地球组件会通过响应式数据自动更新
  },
)
</script>

<template>
  <div class="home-view">
    <!-- 顶部导航 -->
    <AppHeader />

    <!-- 主内容区 -->
    <div class="main-content">
      <!-- 左侧面板：时期信息 -->
      <aside class="left-panel">
        <PeriodInfo />
      </aside>

      <!-- 中央：3D 地球 -->
      <main class="globe-container">
        <Globe3D ref="globeRef" />
      </main>

      <!-- 右侧：事件列表 -->
      <aside class="right-panel">
        <EventPanel />
      </aside>
    </div>

    <!-- 底部时间轴 -->
    <footer class="timeline-area">
      <TimeTimeline />
    </footer>
  </div>
</template>

<style scoped>
.home-view {
  display: flex;
  flex-direction: column;
  height: 100vh;
  width: 100vw;
  background: var(--bg-primary);
  overflow: hidden;
}

.main-content {
  flex: 1;
  display: flex;
  min-height: 0;
}

.left-panel {
  width: 280px;
  flex-shrink: 0;
  border-right: 1px solid var(--border-color);
  overflow-y: auto;
}

.globe-container {
  flex: 1;
  position: relative;
  overflow: hidden;
}

.right-panel {
  width: 340px;
  flex-shrink: 0;
  border-left: 1px solid var(--border-color);
  overflow-y: auto;
}

.timeline-area {
  height: 100px;
  flex-shrink: 0;
  border-top: 1px solid var(--border-color);
  background: var(--bg-secondary);
}

/* 响应式：小屏隐藏侧边面板 */
@media (max-width: 1200px) {
  .left-panel,
  .right-panel {
    width: 240px;
  }
}

@media (max-width: 900px) {
  .left-panel {
    display: none;
  }
}
</style>
