<script setup lang="ts">
import { useRouter } from 'vue-router'
import { HomeFilled } from '@element-plus/icons-vue'
const router = useRouter()
</script>

<template>
  <div class="not-found">
    <h1>404</h1>
    <p>页面不存在</p>
    <el-button type="primary" @click="router.push('/')">
      <el-icon><HomeFilled /></el-icon>
      返回首页
    </el-button>
  </div>
</template>

<style scoped>
.not-found {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background: var(--bg-primary);
  color: var(--text-primary);
}
.not-found h1 { font-size: 120px; margin: 0; color: var(--accent-primary); }
.not-found p { font-size: 18px; color: var(--text-secondary); margin-bottom: 24px; }
</style>
