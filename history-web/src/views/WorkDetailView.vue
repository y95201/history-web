<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'
import { getWorkDetail, formatRange } from '@/api/knowledge'
import type { WorkDetail } from '@/api/knowledge'
import KnowledgeRelations from '@/components/KnowledgeRelations.vue'
import { isUntranslated } from '@/utils/title'
import '@/styles/detail.css'

const route = useRoute()
const router = useRouter()

const work = ref<WorkDetail | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const yearFilter = computed(() => {
  const y = route.query.year
  return y != null && y !== '' && !Number.isNaN(Number(y)) ? Number(y) : null
})

const WORK_TYPES: Record<string, string> = {
  book: '书籍',
  painting: '绘画',
  sculpture: '雕塑',
  architecture: '建筑',
  music: '音乐',
  poetry: '诗歌',
  artifact: '文物',
  film: '电影',
  other: '其他',
}

const typeName = computed(() => WORK_TYPES[work.value?.work_type || ''] || '历史作品')
const typeIcon = computed(() => {
  switch (work.value?.work_type) {
    case 'book':
    case 'poetry': return '书'
    case 'painting': return '画'
    case 'sculpture': return '雕'
    case 'architecture': return '筑'
    case 'music': return '乐'
    default: return '作'
  }
})

const creationText = computed(() =>
  formatRange(
    work.value?.creation_start_year ?? work.value?.created_year,
    work.value?.creation_end_year ?? null,
  ),
)

const copyrightText = computed(() => {
  const w = work.value
  if (!w) return ''
  if (w.copyright_status === 'public_domain' || w.license?.includes('公有')) return '原作已进入公有领域'
  if (w.copyright_status === 'copyrighted') return '受版权保护'
  if (w.license) return w.license
  return '版权状态未标注'
})

async function load() {
  loading.value = true
  error.value = null
  try {
    work.value = await getWorkDetail(Number(route.params.id))
  } catch (e: any) {
    error.value = e?.message || '作品数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function goBack() { router.push('/') }
</script>

<template>
  <div class="dp-page">
    <div class="dp-container">
      <div class="dp-back" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div v-if="loading" class="dp-loading">加载作品资料…</div>
      <div v-else-if="error" class="dp-error">{{ error }}</div>

      <template v-else-if="work">
        <div class="dp-card">
          <header class="dp-hero">
            <div class="dp-avatar square">{{ typeIcon }}</div>
            <div class="dp-hero-main">
              <div class="dp-kicker">历史作品 · {{ typeName }}</div>
              <h1 class="dp-title">{{ work.title }}</h1>
              <div v-if="isUntranslated(work.title)" class="dp-untranslated">
                该条目暂无中文译名，暂显示原书名
              </div>
              <div class="dp-subtitle">
                <template v-if="work.title_en">{{ work.title_en }} · </template>
                创作于 {{ creationText }}
              </div>

              <div class="dp-tags">
                <span class="dp-tag">{{ typeName }}</span>
                <span v-if="work.creator_display" class="dp-tag muted">创作者：{{ work.creator_display }}</span>
                <span v-if="work.civilization" class="dp-tag blue">{{ work.civilization.name }}</span>
                <span v-if="work.origin_location" class="dp-tag muted">{{ work.origin_location }}</span>
              </div>
            </div>
          </header>

          <div class="dp-body">
            <!-- 作品展示区：无授权图片时使用占位，不加载错误图片 -->
            <section class="dp-section">
              <h3>作品展示</h3>
              <div class="work-display">
                <div class="work-placeholder">
                  <span class="wp-icon">{{ typeIcon }}</span>
                  <span class="wp-text">暂无授权图片资源</span>
                  <span class="wp-hint">原作属公有领域，数字化图片的授权情况需单独确认</span>
                </div>
              </div>
            </section>

            <section v-if="work.description" class="dp-section">
              <h3>作品介绍</h3>
              <p class="dp-text">{{ work.description }}</p>
            </section>

            <section class="dp-section">
              <h3>作品信息</h3>
              <div class="dp-grid">
                <div class="dp-kv">
                  <div class="dp-kv-label">作品类型</div>
                  <div class="dp-kv-value">{{ typeName }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">创作时间</div>
                  <div class="dp-kv-value">{{ creationText }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">创作者</div>
                  <div class="dp-kv-value">{{ work.creator_display || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">所属文明</div>
                  <div class="dp-kv-value">{{ work.civilization?.name || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">创作地</div>
                  <div class="dp-kv-value">{{ work.origin_location || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">版权状态</div>
                  <div class="dp-kv-value">{{ copyrightText }}</div>
                </div>
              </div>
            </section>

            <section v-if="work.content" class="dp-section">
              <h3>作品内容</h3>
              <p class="dp-text">{{ work.content }}</p>
            </section>

            <KnowledgeRelations :type="'work'" :id="Number(route.params.id)" :year="yearFilter" title="相关人物 · 事件 · 地点" />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.work-display {
  display: flex;
  justify-content: center;
}
.work-placeholder {
  width: 100%;
  max-width: 420px;
  aspect-ratio: 4 / 3;
  border: 1px dashed var(--border-color);
  border-radius: 10px;
  background:
    radial-gradient(circle at 50% 35%, rgba(212, 168, 83, 0.07), transparent 60%),
    var(--bg-tertiary);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  color: var(--text-muted);
}
.wp-icon {
  font-size: 40px;
  color: rgba(212, 168, 83, 0.5);
  border: 1px solid rgba(212, 168, 83, 0.25);
  border-radius: 12px;
  width: 74px;
  height: 74px;
  display: flex;
  align-items: center;
  justify-content: center;
}
.wp-text { font-size: 13px; }
.wp-hint { font-size: 11px; opacity: 0.7; padding: 0 18px; text-align: center; line-height: 1.5; }
</style>
