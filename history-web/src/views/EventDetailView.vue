<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Location } from '@element-plus/icons-vue'
import { getEventDetail, formatYear } from '@/api/history'
import type { HistoricalEvent } from '@/api/history'
import KnowledgeRelations from '@/components/KnowledgeRelations.vue'
import { isUntranslated } from '@/utils/title'
import '@/styles/detail.css'

const route = useRoute()
const router = useRouter()

const event = ref<HistoricalEvent | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const yearFilter = computed(() => {
  const y = route.query.year
  return y != null && y !== '' && !Number.isNaN(Number(y)) ? Number(y) : null
})

const yearText = computed(() => {
  const e = event.value
  if (!e) return ''
  return e.year_display || formatYear(e.start_year, e.end_year)
})

// 空壳事件（wikidata 批量导入、无正文）给出前往维基百科的入口
const noContent = computed(() => {
  const e = event.value
  if (!e) return false
  return !(e.summary?.trim()) && !(e.detail?.trim())
})

const wikidataUrl = computed(() => {
  const e = event.value
  const qid = e?.external_id?.match(/^wikidata:(Q\d+)$/)?.[1]
  return qid ? `https://www.wikidata.org/wiki/${qid}` : null
})

const wikiSearchUrl = computed(() => {
  const e = event.value
  if (!e) return null
  const term = (e.title_en?.trim() || e.title).trim()
  return `https://zh.wikipedia.org/w/index.php?search=${encodeURIComponent(term)}`
})

async function loadEvent() {
  loading.value = true
  error.value = null
  try {
    event.value = await getEventDetail(Number(route.params.id))
  } catch (e: any) {
    error.value = e?.message || '事件数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(loadEvent)

function goBack() { router.push('/') }

function locateOnGlobe() {
  const e = event.value
  if (!e?.latitude || !e?.longitude) return
  router.push({
    path: '/',
    query: {
      focusLat: String(e.latitude),
      focusLng: String(e.longitude),
      focusName: e.title,
    },
  })
}
</script>

<template>
  <div class="dp-page">
    <div class="dp-container">
      <div class="dp-back" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div v-if="loading" class="dp-loading">加载历史事件…</div>
      <div v-else-if="error" class="dp-error">{{ error }}</div>

      <template v-else-if="event">
        <div class="dp-card">
          <header class="dp-hero">
            <div class="dp-avatar square">事</div>
            <div class="dp-hero-main">
              <div class="dp-kicker">历史事件</div>
              <h1 class="dp-title">{{ event.title }}</h1>
              <div v-if="isUntranslated(event.title)" class="dp-untranslated">
                该条目暂无中文译名，暂显示原文标题
              </div>
              <div class="dp-subtitle">
                <span class="dp-tag">{{ yearText }}</span>
                <span v-if="event.period?.name" class="dp-tag muted" style="margin-left: 6px">{{ event.period.name }}</span>
              </div>

              <div class="dp-tags">
                <span v-if="event.location" class="dp-tag blue">
                  <el-icon><Location /></el-icon>
                  {{ event.location }}
                </span>
                <span
                  v-if="event.latitude && event.longitude"
                  class="dp-tag muted"
                >{{ Number(event.latitude).toFixed(2) }}, {{ Number(event.longitude).toFixed(2) }}</span>
              </div>

              <button
                v-if="event.latitude && event.longitude"
                class="dp-btn"
                @click="locateOnGlobe"
              >📍 在 3D 地球上定位</button>
            </div>
          </header>

          <div class="dp-body">
            <section v-if="event.summary" class="dp-section">
              <h3>事件简介</h3>
              <p class="dp-text">{{ event.summary }}</p>
            </section>

            <section v-if="event.detail" class="dp-section">
              <h3>详细内容</h3>
              <p class="dp-text">{{ event.detail }}</p>
            </section>

            <section v-if="noContent" class="dp-section dp-empty-hint">
              <h3>暂无详细内容</h3>
              <p class="dp-text">
                该事件来自 Wikidata 开放数据集，目前仅有基础信息，尚无中文详情。
                你可以前往维基百科或 Wikidata 查阅资料，帮助补全这条记录。
              </p>
              <div class="dp-empty-links">
                <a v-if="wikiSearchUrl" :href="wikiSearchUrl" target="_blank" rel="noopener">在维基百科搜索 ↗</a>
                <a v-if="wikidataUrl" :href="wikidataUrl" target="_blank" rel="noopener">查看 Wikidata 条目 ↗</a>
              </div>
            </section>

            <KnowledgeRelations
              :type="'event'"
              :id="Number(route.params.id)"
              :year="yearFilter"
              title="相关人物 · 地点 · 政权"
            />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>
