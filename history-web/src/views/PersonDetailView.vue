<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'
import { getPersonDetail, formatYear } from '@/api/knowledge'
import type { PersonDetail } from '@/api/knowledge'
import { getPersonRoutes, routeYearText } from '@/api/routes'
import type { HistoricalRoute } from '@/api/routes'
import KnowledgeRelations from '@/components/KnowledgeRelations.vue'
import { isUntranslated } from '@/utils/title'
import '@/styles/detail.css'

const route = useRoute()
const router = useRouter()

const person = ref<PersonDetail | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const relatedRoutes = ref<HistoricalRoute[]>([])

// 时间过滤：URL 带 ?year= 时只展示该年份有效的关系
const yearFilter = computed(() => {
  const y = route.query.year
  return y != null && y !== '' && !Number.isNaN(Number(y)) ? Number(y) : null
})

const lifeSpan = computed(() => {
  const p = person.value
  if (!p) return ''
  const b = p.birth_year != null ? formatYear(p.birth_year) : '生年不详'
  const d = p.death_year != null ? formatYear(p.death_year) : '卒年不详'
  return `${b} — ${d}`
})

const uncertainBirth = computed(() => person.value?.birth_year_precision === 'approximate')
const uncertainDeath = computed(() => person.value?.death_year_precision === 'approximate')

const aliases = computed(() => {
  const p = person.value
  if (!p) return [] as string[]
  const list: string[] = []
  if (p.other_names) list.push(...p.other_names.split(/[,，、]/).map((s) => s.trim()).filter(Boolean))
  if (Array.isArray(p.alternative_names)) list.push(...p.alternative_names)
  if (p.original_name) list.push(p.original_name)
  return [...new Set(list)]
})

const timeline = computed(() => {
  const list = [...(person.value?.events || [])]
  return list
    .filter((e) => e.start_year != null)
    .sort((a, b) => (a.start_year || 0) - (b.start_year || 0))
})

async function load() {
  loading.value = true
  error.value = null
  try {
    person.value = await getPersonDetail(Number(route.params.id))
    // 相关路线（失败不影响人物主体展示）
    relatedRoutes.value = await getPersonRoutes(Number(route.params.id)).catch(() => [])
  } catch (e: any) {
    error.value = e?.message || '人物数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function goBack() { router.push('/') }

/** 在地球上探索某条路线：跳回首页并定位到起点、自动播放 */
function exploreRoute(r: HistoricalRoute) {
  const q: Record<string, string> = { routeId: String(r.id), autoplay: '1' }
  const first = (r.stops || []).find((s) => s.latitude != null && s.longitude != null)
  if (first) {
    q.focusLat = String(first.latitude)
    q.focusLng = String(first.longitude)
    q.focusName = first.name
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

      <div v-if="loading" class="dp-loading">加载人物档案…</div>
      <div v-else-if="error" class="dp-error">{{ error }}</div>

      <template v-else-if="person">
        <div class="dp-card">
          <header class="dp-hero">
            <div class="dp-avatar">{{ person.name?.slice(0, 1) || '人' }}</div>
            <div class="dp-hero-main">
              <div class="dp-kicker">历史人物</div>
              <h1 class="dp-title">{{ person.name }}</h1>
              <div v-if="isUntranslated(person.name)" class="dp-untranslated">
                该条目暂无中文译名，暂显示原文姓名
              </div>
              <div class="dp-subtitle">
                <template v-if="person.name_en">{{ person.name_en }} · </template>
                {{ lifeSpan }}
                <span v-if="uncertainBirth || uncertainDeath" class="dp-tag muted" style="margin-left: 6px">年代存疑</span>
              </div>

              <div class="dp-tags">
                <span v-if="person.category" class="dp-tag">{{ person.category }}</span>
                <span v-if="person.occupation" class="dp-tag muted">{{ person.occupation }}</span>
                <span v-if="person.gender === 'male'" class="dp-tag muted">男</span>
                <span v-if="person.gender === 'female'" class="dp-tag muted">女</span>
                <span
                  v-if="person.civilization"
                  class="dp-tag blue"
                  @click="router.push(`/graph/civilization/${person.civilization.id}`)"
                  style="cursor: pointer"
                >{{ person.civilization.name }}</span>
                <span
                  v-if="person.political_entity"
                  class="dp-tag blue"
                  @click="router.push(`/graph/political_entity/${person.political_entity.id}`)"
                  style="cursor: pointer"
                >{{ person.political_entity.name }}</span>
              </div>

              <div v-if="aliases.length" class="dp-subtitle">
                别名：{{ aliases.join(' · ') }}
              </div>
            </div>
          </header>

          <div class="dp-body">
            <section v-if="person.summary" class="dp-section">
              <h3>人物简介</h3>
              <p class="dp-text">{{ person.summary }}</p>
            </section>

            <section class="dp-section">
              <h3>基本信息</h3>
              <div class="dp-grid">
                <div class="dp-kv">
                  <div class="dp-kv-label">出生</div>
                  <div class="dp-kv-value">
                    {{ person.birth_year != null ? formatYear(person.birth_year) : '不详' }}
                    <span v-if="uncertainBirth" class="dp-tag muted">约</span>
                  </div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">逝世</div>
                  <div class="dp-kv-value">
                    {{ person.death_year != null ? formatYear(person.death_year) : '不详' }}
                    <span v-if="uncertainDeath" class="dp-tag muted">约</span>
                  </div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">出生地</div>
                  <div class="dp-kv-value">{{ person.birth_place || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">所属文明</div>
                  <div class="dp-kv-value">{{ person.civilization?.name || '不详' }}</div>
                </div>
              </div>
            </section>

            <section v-if="person.biography" class="dp-section">
              <h3>人物生平</h3>
              <p class="dp-text">{{ person.biography }}</p>
            </section>

            <section v-if="person.works?.length" class="dp-section">
              <h3>相关著作</h3>
              <ul class="dp-work-list">
                <li
                  v-for="w in person.works"
                  :key="w.id"
                  class="dp-work-item"
                  @click="router.push(`/work/${w.id}`)"
                >
                  <span class="dp-work-icon">书</span>
                  <span class="dp-work-title">{{ w.title }}</span>
                  <span v-if="w.work_type" class="dp-tag muted">{{ w.work_type }}</span>
                </li>
              </ul>
            </section>

            <section v-if="timeline.length" class="dp-section">
              <h3>人物活动时间轴</h3>
              <ul class="dp-timeline">
                <li
                  v-for="ev in timeline"
                  :key="ev.id"
                  class="dp-tl-item"
                  @click="router.push(`/event/${ev.id}`)"
                >
                  <div class="dp-tl-year">{{ formatYear(ev.start_year) }}</div>
                  <div class="dp-tl-title">{{ ev.title }}</div>
                </li>
              </ul>
            </section>

            <section v-if="relatedRoutes.length" class="dp-section">
              <h3>活动轨迹与相关路线</h3>
              <div class="person-route-list">
                <div
                  v-for="r in relatedRoutes"
                  :key="r.id"
                  class="person-route-item"
                  @click="router.push(`/route/${r.id}`)"
                >
                  <span class="pr-dot" :style="{ background: r.display_color }"></span>
                  <div class="pr-main">
                    <div class="pr-name">{{ r.name }}</div>
                    <div class="pr-meta">
                      {{ r.route_type_label }} · {{ routeYearText(r) }} · {{ (r.stops || []).length }} 个节点
                    </div>
                  </div>
                  <button class="dp-btn" @click.stop="exploreRoute(r)">在地球上探索</button>
                </div>
              </div>
              <p class="dp-text route-hint">
                路线节点依据史料记载的时间顺序排列；仅部分节点有明确到访顺序时，未确定的行程不会按地理距离臆测连线。
              </p>
            </section>

            <KnowledgeRelations :type="'person'" :id="Number(route.params.id)" :year="yearFilter" title="知识关联" />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.dp-work-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 10px;
}
.dp-work-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  background: var(--bg-tertiary);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  cursor: pointer;
  transition: border-color 0.15s;
}
.dp-work-item:hover { border-color: rgba(212, 168, 83, 0.4); }
.dp-work-icon {
  flex: none;
  width: 28px;
  height: 28px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  background: var(--status-info-surface);
  color: var(--status-info);
  font-size: 13px;
}
.dp-work-title {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text-primary);
  font-size: 14px;
}
.person-route-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.person-route-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  background: var(--bg-tertiary);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  cursor: pointer;
  transition: all 0.15s;
}
.person-route-item:hover {
  border-color: rgba(212, 168, 83, 0.4);
}
.pr-dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  flex: none;
  box-shadow: 0 0 10px currentColor;
}
.pr-main {
  flex: 1;
  min-width: 0;
}
.pr-name {
  font-size: 14.5px;
  color: var(--text-primary);
  font-weight: 600;
  margin-bottom: 3px;
}
.pr-meta {
  font-size: 12px;
  color: var(--text-muted);
}
.route-hint {
  margin-top: 10px;
  font-size: 12px;
  color: var(--text-muted);
}
</style>
