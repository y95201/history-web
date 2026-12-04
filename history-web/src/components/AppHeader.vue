<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'

const router = useRouter()
const searchQuery = ref('')

function onSearch() {
  if (searchQuery.value.trim()) {
    ElMessage.info(`搜索功能开发中：${searchQuery.value}`)
    // Phase 3 实现真实搜索
  }
}

function goHome() {
  router.push('/')
}
</script>

<template>
  <header class="app-header">
    <div class="header-left">
      <div class="logo" @click="goHome">
        <el-icon :size="24"><Globe /></el-icon>
        <span class="logo-text">History Atlas</span>
        <span class="logo-sub">全球历史时空探索</span>
      </div>
    </div>

    <div class="header-center">
      <div class="search-box">
        <el-input
          v-model="searchQuery"
          placeholder="搜索历史事件、人物、地点..."
          :prefix-icon="Search"
          clearable
          size="default"
          @keyup.enter="onSearch"
        />
        <el-button type="primary" @click="onSearch">搜索</el-button>
      </div>
    </div>

    <div class="header-right">
      <el-tooltip content="3D 历史场景（即将上线）" placement="bottom">
        <el-button circle>
          <el-icon><Box /></el-icon>
        </el-button>
      </el-tooltip>
      <el-tooltip content="帮助" placement="bottom">
        <el-button circle>
          <el-icon><QuestionFilled /></el-icon>
        </el-button>
      </el-tooltip>
      <el-tooltip content="用户中心" placement="bottom">
        <el-button circle>
          <el-icon><User /></el-icon>
        </el-button>
      </el-tooltip>
    </div>
  </header>
</template>

<script lang="ts">
import { Search } from '@element-plus/icons-vue'
</script>

<style scoped>
.app-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 20px;
  background: var(--bg-secondary);
  border-bottom: 1px solid var(--border-color);
  height: 56px;
  flex-shrink: 0;
}

.header-left {
  flex-shrink: 0;
}

.logo {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  color: var(--accent-primary);
}

.logo-text {
  font-size: 18px;
  font-weight: 700;
  letter-spacing: 1px;
  color: var(--text-primary);
}

.logo-sub {
  font-size: 11px;
  color: var(--text-muted);
  padding-left: 4px;
  border-left: 1px solid var(--border-color);
}

.header-center {
  flex: 1;
  max-width: 500px;
  margin: 0 24px;
}

.search-box {
  display: flex;
  gap: 8px;
}

.header-right {
  display: flex;
  gap: 8px;
}

.header-right .el-button {
  background: var(--bg-tertiary);
  border: 1px solid var(--border-color);
  color: var(--text-secondary);
}

.header-right .el-button:hover {
  color: var(--accent-primary);
  border-color: var(--accent-primary);
}
</style>
