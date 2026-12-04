<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'

const route = useRoute()
const router = useRouter()

function goBack() { router.push('/') }
</script>

<template>
  <div class="detail-page">
    <div class="detail-container">
      <div class="back-btn" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div class="placeholder">
        <el-icon :size="64" color="var(--accent-primary)"><Picture /></el-icon>
        <h1>历史作品详情</h1>
        <p>作品 ID: {{ route.params.id }}</p>
        <p class="phase-notice">Phase 3 将接入真实 API 数据</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.detail-page { min-height: 100vh; background: var(--bg-primary); padding: 40px 20px; }
.detail-container { max-width: 800px; margin: 0 auto; }
.back-btn { display: inline-flex; align-items: center; gap: 6px; color: var(--accent-primary); cursor: pointer; margin-bottom: 24px; }
.placeholder { text-align: center; padding: 80px 20px; background: var(--bg-secondary); border-radius: 12px; border: 1px solid var(--border-color); }
.placeholder h1 { margin: 16px 0 8px; color: var(--text-primary); }
.placeholder p { color: var(--text-secondary); }
.phase-notice { color: var(--text-muted); font-size: 12px; margin-top: 16px; }
</style>
