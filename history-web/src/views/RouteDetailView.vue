<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, VideoPlay } from '@element-plus/icons-vue'
import { getRouteDetail, routeYearText } from '@/api/routes'
import type { HistoricalRoute } from '@/api/routes'
import { formatYear, entityRoute } from '@/api/knowledge'
import KnowledgeRelations from '@/components/KnowledgeRelations.vue'
import '@/styles/detail.css'

const route = useRoute()
const router = useRouter()

const data = ref<HistoricalRoute | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const stops = computed(() => data.value?.stops || [])

/** 第一个有坐标的节点（用于地球定位） */
const firstCoord = computed(() => {
  const s = stops.value.find((x) => x.latitude != null && x.longitude != null)
  return s ? { lat: s.latitude, lng: s.longitude, name: s.name } : null
})

function stopYear(s: { arrival_year?: number | null; departure_year?: number | null }): string {
  if (s.arrival_year == null && s.departure_year == null) return '时间不详'
  if (s.arrival_year != null && s.departure_year != null && s.arrival_year !== s.departure_year) {
    return `${formatYear(s.arrival_year)} — ${formatYear(s.departure_year)}`
  }
  return formatYear(s.arrival_year ?? s.departure_year)
}

async function load() {
  loading.value = true
  error.value = null
  try {
    data.value = await getRouteDetail(Number(route.params.id))
  } catch (e: any) {
    error.value = e?.message || '路线数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function goBack() {
  router.push('/')
}

function playOnGlobe() {
  const q: Record<string, string> = { routeId: String(route.params.id), autoplay: '1' }
  if (firstCoord.value) {
    q.focusLat = String(firstCoord.value.lat)
    q.focusLng = String(firstCoord.value.lng)
    q.focusName = firstCoord.value.name
  }
  router.push({ path: '/', query: q })
}
</script>

<template>
  <div class="dp-page">
    <div class="dp-container">
      <div class="dp-back" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div v-if="loading" class="dp-loading">加载历史路线…</div>
      <div v-else-if="error" class="dp-error">{{ error }}</div>

      <template v-else-if="data">
        <div class="dp-card">
          <header class="dp-hero">
            <div class="dp-avatar square route-avatar">
              <span class="route-dot" :style="{ background: data.display_color }"></span>
            </div>
            <div class="dp-hero-main">
              <div class="dp-kicker">历史路线 · {{ data.route_type_label }}</div>
              <h1 class="dp-title">{{ data.name }}</h1>
              <div class="dp-subtitle">
                <template v-if="data.original_name">{{ data.original_name }} · </template>
                {{ routeYearText(data) }}
              </div>
              <div class="dp-tags">
                <span class="dp-tag">{{ data.evidence_label }}</span>
                <span class="dp-tag muted">可信度：{{ data.confidence_label }}</span>
                <span
                  v-if="data.civilization"
                  class="dp-tag blue"
                  style="cursor: pointer"
                  @click="router.push(`/graph/civilization/${data.civilization.id}`)"
                >{{ data.civilization.name }}</span>
                <span
                  v-if="data.political_entity"
                  class="dp-tag blue"
                  style="cursor: pointer"
                  @click="router.push(`/graph/political_entity/${data.political_entity.id}`)"
                >{{ data.political_entity.name }}</span>
              </div>
              <button class="dp-btn solid" @click="playOnGlobe">
                <el-icon><VideoPlay /></el-icon>
                在地球上播放
              </button>
            </div>
          </header>

          <div class="dp-body">
            <section v-if="data.description" class="dp-section">
              <h3>路线简介</h3>
              <p class="dp-text">{{ data.description }}</p>
            </section>

            <section class="dp-section">
              <h3>基本信息</h3>
              <div class="dp-grid">
                <div class="dp-kv">
                  <div class="dp-kv-label">路线类型</div>
                  <div class="dp-kv-value">{{ data.route_type_label }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">历史时期</div>
                  <div class="dp-kv-value">{{ routeYearText(data) }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">起点</div>
                  <div class="dp-kv-value">
                    <span
                      v-if="data.start_place"
                      class="dp-link"
                      @click="router.push(`/place/${data.start_place.id}`)"
                    >{{ data.start_place.name }}</span>
                    <span v-else>不详</span>
                  </div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">终点</div>
                  <div class="dp-kv-value">
                    <span
                      v-if="data.end_place"
                      class="dp-link"
                      @click="router.push(`/place/${data.end_place.id}`)"
                    >{{ data.end_place.name }}</span>
                    <span v-else>不详</span>
                  </div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">史料依据</div>
                  <div class="dp-kv-value">{{ data.evidence_label }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">路线可信度</div>
                  <div class="dp-kv-value">{{ data.confidence_label }}</div>
                </div>
              </div>
            </section>

            <section v-if="stops.length" class="dp-section">
              <h3>经过地点</h3>
              <ul class="dp-timeline">
                <li
                  v-for="s in stops"
                  :key="s.id"
                  class="dp-tl-item"
                  :class="{ 'stop-unknown': s.segment_unknown }"
                  @click="s.place_id ? router.push(`/place/${s.place_id}`) : null"
                >
                  <div class="dp-tl-year">
                    第 {{ s.sequence }} 站 · {{ stopYear(s) }}
                    <span v-if="s.segment_unknown" class="dp-tag muted" style="margin-left: 6px">前段路径未知</span>
                  </div>
                  <div class="dp-tl-title">
                    {{ s.name }}
                    <span v-if="s.is_pivot" class="dp-tag" style="margin-left: 6px">关键节点</span>
                  </div>
                  <div v-if="s.description" class="stop-desc">{{ s.description }}</div>
                </li>
              </ul>
            </section>

            <section v-if="data.people?.length" class="dp-section">
              <h3>相关人物</h3>
              <div class="dp-tags">
                <span
                  v-for="p in data.people"
                  :key="p.id"
                  class="dp-tag blue"
                  style="cursor: pointer"
                  @click="router.push(`/person/${p.id}`)"
                >{{ p.name }}</span>
              </div>
            </section>

            <section v-if="data.events?.length" class="dp-section">
              <h3>相关历史事件</h3>
              <div class="dp-tags">
                <span
                  v-for="e in data.events"
                  :key="e.id"
                  class="dp-tag blue"
                  style="cursor: pointer"
                  @click="router.push(`/event/${e.id}`)"
                >{{ e.name }}</span>
              </div>
            </section>

            <section v-if="data.historical_background" class="dp-section">
              <h3>历史背景</h3>
              <p class="dp-text">{{ data.historical_background }}</p>
            </section>

            <section v-if="data.uncertainty_note" class="dp-section">
              <h3>不确定性说明</h3>
              <p class="dp-text">{{ data.uncertainty_note }}</p>
            </section>

            <section v-if="data.source_reference" class="dp-section">
              <h3>史料来源</h3>
              <p class="dp-text">
                {{ data.source_reference.title }}
                <template v-if="data.source_reference.author"> · {{ data.source_reference.author }}</template>
                <template v-if="data.source_reference.publish_year"> · {{ data.source_reference.publish_year }}</template>
              </p>
            </section>

            <KnowledgeRelations
              type="route"
              :id="Number(route.params.id)"
              title="知识关联"
            />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.route-avatar {
  position: relative;
}
.route-dot {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  box-shadow: 0 0 22px currentColor;
}
.stop-desc {
  font-size: 12.5px;
  color: var(--text-muted);
  line-height: 1.6;
  margin-top: 3px;
}
.stop-unknown .dp-tl-year {
  color: var(--accent-danger, #c85a54);
}
</style>
