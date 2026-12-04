<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'
import type { HistoricalEvent } from '@/api/history'

const route = useRoute()
const router = useRouter()
const event = ref<HistoricalEvent | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

async function loadEvent() {
  loading.value = true
  // Phase 3 替换为真实 API
  // try {
  //   event.value = await getEventDetail(Number(route.params.id))
  // } catch (err: any) {
  //   error.value = err.message
  // } finally {
  //   loading.value = false
  // }

  // Mock 数据
  const mockEvents: Record<number, HistoricalEvent> = {
    1: { id: 1, title: '马拉松战役', start_year: -490, location: '希腊马拉松', latitude: 38.15, longitude: 23.97, summary: '雅典军队在马拉松平原击败波斯入侵军，捍卫了希腊的自由。', detail: '公元前 490 年，波斯国王大流士一世派遣大军入侵希腊。雅典人在米太亚得的率领下，在马拉松平原与波斯军队展开决战。雅典军队约 10000 人，波斯军队约 25000 人。希腊军队利用地形优势和密集方阵战术，击败了波斯军队。战后，雅典士兵菲迪皮德斯跑回雅典报捷，现代马拉松比赛即源于此。', year_display: '公元前 490 年' },
    5: { id: 5, title: '罗马帝国鼎盛', start_year: 100, location: '罗马', latitude: 41.9, longitude: 12.5, summary: '罗马帝国在图拉真统治下达到领土最大时期，横跨三大洲。', detail: '公元 100 年左右，罗马帝国处于黄金时代。图拉真皇帝将帝国版图扩展到最大，从大西洋到美索不达米亚，从苏格兰到北非。罗马法律、拉丁语、基督教和罗马道路系统深刻影响了后来的西方文明。', year_display: '公元 100 年' },
    9: { id: 9, title: '阿拔斯王朝建立', start_year: 750, location: '巴格达', latitude: 33.3, longitude: 44.4, summary: '阿拔斯王朝取代倭马亚王朝，伊斯兰文明进入黄金时代。', detail: '公元 750 年，阿拔斯家族推翻了倭马亚王朝，建立了阿拉伯帝国的第二个王朝。新王朝将首都迁至巴格达，在其统治下，伊斯兰文明达到了鼎盛。数学、天文学、医学、哲学等领域取得了重大成就，"智慧宫"成为当时世界的学术中心。', year_display: '公元 750 年' },
    13: { id: 13, title: '郑和下西洋', start_year: 1405, end_year: 1433, location: '中国', latitude: 32.0, longitude: 119.0, summary: '明朝郑和七下西洋，远航至东非，是世界航海史上的壮举。', detail: '从公元 1405 年到 1433 年，明朝航海家郑和率领当时世界上最大的船队七下西洋。船队访问了东南亚、南亚、中东和东非的 30 多个国家和地区。郑和的航行展示了中国强大的海上实力，但之后明朝停止了远洋活动。', year_display: '公元 1405-1433 年' },
  }

  try {
    const id = Number(route.params.id)
    event.value = mockEvents[id] || {
      id, title: '历史事件详情',
      start_year: -500,
      summary: '这是一个占位事件。Phase 3 将接入真实 API 数据。',
      detail: '在 Phase 3 中，所有事件数据将通过 Laravel API 从数据库中读取。OwlAdmin 后台可以管理所有历史事件的增删改查。',
      year_display: '数据加载中...',
    }
  } catch (err: any) {
    error.value = err.message
  } finally {
    loading.value = false
  }
}

onMounted(loadEvent)

function goBack() {
  router.push('/')
}
</script>

<template>
  <div class="detail-page">
    <div class="detail-container">
      <div class="back-btn" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div v-if="loading" class="loading-state">
        <el-icon class="is-loading" :size="48"><Loading /></el-icon>
        <p>加载历史事件详情...</p>
      </div>

      <div v-else-if="error" class="error-state">
        <el-icon :size="48"><Warning /></el-icon>
        <p>{{ error }}</p>
      </div>

      <div v-else-if="event" class="event-detail">
        <header class="event-header">
          <div class="event-year-badge">{{ event.year_display }}</div>
          <h1 class="event-title">{{ event.title }}</h1>
          <div v-if="event.location" class="event-location">
            <el-icon><Location /></el-icon>
            {{ event.location }}
            <span v-if="event.latitude && event.longitude" class="coords">
              ({{ event.latitude }}, {{ event.longitude }})
            </span>
          </div>
        </header>

        <div class="event-content">
          <section class="summary-section">
            <h3>事件简介</h3>
            <p>{{ event.summary }}</p>
          </section>

          <section v-if="event.detail" class="detail-section">
            <h3>详细内容</h3>
            <p>{{ event.detail }}</p>
          </section>

          <section class="related-section">
            <h3>相关内容</h3>
            <div class="related-placeholder">
              <el-empty description="相关人物、作品、地点等将在 Phase 3 后接入">
                <p class="phase-notice">当前为 Phase 1 Mock 数据</p>
              </el-empty>
            </div>
          </section>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.detail-page {
  min-height: 100vh;
  background: var(--bg-primary);
  padding: 40px 20px;
}

.detail-container {
  max-width: 800px;
  margin: 0 auto;
}

.back-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--accent-primary);
  cursor: pointer;
  font-size: 14px;
  margin-bottom: 24px;
  transition: opacity 0.2s;
}

.back-btn:hover {
  opacity: 0.8;
}

.loading-state, .error-state {
  text-align: center;
  padding: 80px 20px;
  color: var(--text-muted);
}

.event-detail {
  background: var(--bg-secondary);
  border-radius: 12px;
  border: 1px solid var(--border-color);
  overflow: hidden;
}

.event-header {
  padding: 40px;
  background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-tertiary) 100%);
  border-bottom: 1px solid var(--border-color);
}

.event-year-badge {
  display: inline-block;
  padding: 4px 12px;
  background: var(--accent-primary);
  color: var(--bg-primary);
  border-radius: 4px;
  font-size: 12px;
  font-weight: 600;
  margin-bottom: 16px;
}

.event-title {
  font-size: 32px;
  font-weight: 700;
  color: var(--text-primary);
  margin-bottom: 12px;
}

.event-location {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--accent-secondary);
  font-size: 14px;
}

.coords {
  color: var(--text-muted);
  font-size: 12px;
}

.event-content {
  padding: 32px 40px;
}

.event-content section {
  margin-bottom: 32px;
}

.event-content h3 {
  font-size: 16px;
  font-weight: 600;
  color: var(--accent-primary);
  margin-bottom: 12px;
  padding-bottom: 8px;
  border-bottom: 1px solid var(--border-color);
}

.event-content p {
  font-size: 15px;
  line-height: 1.8;
  color: var(--text-secondary);
}

.phase-notice {
  font-size: 12px;
  color: var(--text-muted);
}
</style>
