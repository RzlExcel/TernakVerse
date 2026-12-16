<template>
  <div class="min-h-screen bg-[#FFFFFF] dark:bg-[#090909] text-slate-900 dark:text-[#F5F5F5] font-sans antialiased">
    <!-- ENTERPRISE FORENSIC HEADER -->
    <header class="sticky top-0 z-30 bg-white/95 dark:bg-[#111111]/95 backdrop-blur border-b border-slate-200 dark:border-[#1E1E1E] shadow-sm">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start sm:items-center gap-3.5">
          <div class="w-11 h-11 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
            <FileSearch class="w-6 h-6" />
          </div>
          <div>
            <div class="flex flex-wrap items-center gap-2 mb-1">
              <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold tracking-wider uppercase bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-500/20">
                AUDIT TRAIL FORENSIK
              </span>
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-slate-100 dark:bg-[#181818] text-slate-600 dark:text-[#B3B3B3] border border-slate-200 dark:border-[#1E1E1E]">
                ROLE: {{ auth?.user?.role?.toUpperCase() || 'ADMIN' }}
              </span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900 dark:text-[#F5F5F5] flex items-center gap-2">
              <span>TERNAK<span class="text-emerald-600 dark:text-emerald-400">VERSE</span></span>
              <span class="text-xs font-mono font-semibold px-2 py-0.5 rounded bg-teal-500/10 text-teal-700 dark:text-teal-300 border border-teal-500/20">
                LOG AKTIVITAS ADMIN
              </span>
            </h1>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between lg:justify-end gap-3">
          <nav class="flex flex-wrap items-center gap-1.5" aria-label="Navigasi Forensik">
            <a
              :href="portalUrls.admin"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-[#181818] dark:hover:bg-[#1E1E1E] text-slate-700 dark:text-[#F5F5F5] border border-slate-200 dark:border-[#1E1E1E] transition-colors"
            >
              <ArrowLeft class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
              <span>Kembali ke Panel Admin</span>
            </a>
            <a
              :href="portalUrls.dinas"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm transition-colors"
            >
              <LayoutDashboard class="w-3.5 h-3.5" />
              <span>Peta WebGIS Dinas</span>
            </a>
          </nav>

          <ThemeToggle size="sm" compact />

          <div class="pl-3 border-l border-slate-200 dark:border-[#1E1E1E] text-right hidden sm:block">
            <div class="text-xs font-bold text-slate-900 dark:text-[#F5F5F5]">
              {{ auth?.user?.nama || 'Administrator' }}
            </div>
            <div class="text-[11px] font-mono text-slate-500 dark:text-[#B3B3B3]">
              {{ auth?.user?.email || 'admin@banyumaskab.go.id' }}
            </div>
          </div>
        </div>
      </div>
    </header>

    <!-- MAIN CONTENT -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
      <section class="bg-white dark:bg-[#111111] border border-slate-200 dark:border-[#1E1E1E] rounded-xl p-5 shadow-sm">
        <!-- Card Header & Filter Controls -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 mb-4 border-b border-slate-200 dark:border-[#1E1E1E]">
          <div>
            <div class="flex items-center gap-2.5">
              <ShieldAlert class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
              <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-900 dark:text-[#F5F5F5]">
                REKAM JEJAK FORENSIK (AUDIT LOGS)
              </h2>
              <span class="px-2.5 py-0.5 rounded-full text-xs font-mono tabular-nums font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                Total {{ logs?.total || 0 }} Mutasi Data
              </span>
            </div>
            <p class="text-xs text-slate-500 dark:text-[#B3B3B3] mt-1">
              Catatan kronologis perubahan data spasial, populasi, penyakit, dan konfigurasi sistem.
            </p>
          </div>

          <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
            <!-- Action Filter Pills -->
            <div class="flex items-center gap-1 flex-wrap">
              <button
                v-for="act in actionFilters"
                :key="act.key"
                type="button"
                @click="selectAction(act.key)"
                class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono font-bold transition-colors border cursor-pointer"
                :class="
                  selectedAction === act.key
                    ? 'bg-[#171B17] text-white border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40'
                    : 'bg-slate-50 dark:bg-[#181818] text-slate-600 dark:text-[#B3B3B3] border-slate-200 dark:border-[#1E1E1E] hover:text-slate-900 dark:hover:text-[#F5F5F5]'
                "
              >
                {{ act.label }}
              </button>
            </div>

            <!-- Module Filter -->
            <select
              v-model="selectedModule"
              @change="applyFilters(1)"
              aria-label="Filter modul tabel"
              class="h-9 px-2.5 rounded-lg text-xs bg-slate-50 dark:bg-[#181818] border border-slate-200 dark:border-[#1E1E1E] text-slate-900 dark:text-[#F5F5F5] focus:outline-none focus:border-emerald-500"
            >
              <option value="">Semua Modul</option>
              <option v-for="mod in moduleOptions" :key="mod" :value="mod">
                {{ mod }}
              </option>
            </select>

            <!-- Search Input -->
            <div class="relative w-full sm:w-64">
              <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="searchQuery"
                @keyup.enter="triggerImmediateSearch"
                type="text"
                placeholder="Cari operator, tabel, ID, IP..."
                class="w-full h-9 pl-9 pr-3 rounded-lg text-xs bg-slate-50 dark:bg-[#181818] border border-slate-200 dark:border-[#1E1E1E] text-slate-900 dark:text-[#F5F5F5] placeholder-slate-400 focus:outline-none focus:border-emerald-500"
              />
            </div>

            <button
              v-if="hasActiveFilters"
              type="button"
              @click="resetFilters"
              class="h-9 px-3 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-[#181818] dark:hover:bg-[#1E1E1E] text-slate-700 dark:text-[#B3B3B3] border border-slate-200 dark:border-[#1E1E1E] cursor-pointer"
            >
              Reset
            </button>
          </div>
        </div>

        <!-- Audit Log Table -->
        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-[#1E1E1E]">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-100/80 dark:bg-[#181818] text-xs font-semibold text-slate-500 dark:text-[#B3B3B3] border-b border-slate-200 dark:border-[#1E1E1E]">
              <tr>
                <th class="py-3 px-4">Waktu (WIB)</th>
                <th class="py-3 px-4">Operator</th>
                <th class="py-3 px-4">Aksi</th>
                <th class="py-3 px-4">Tabel</th>
                <th class="py-3 px-4">Record ID</th>
                <th class="py-3 px-4">IP address</th>
                <th class="py-3 px-4">Mutasi data</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-[#1E1E1E]" :class="{ 'opacity-60': isNavigating }">
              <tr
                v-for="log in logRows"
                :key="log.id"
                class="hover:bg-slate-50 dark:hover:bg-[#181818] transition-colors align-top"
              >
                <td class="py-3 px-4 font-mono tabular-nums text-slate-500 dark:text-[#B3B3B3] whitespace-nowrap">
                  {{ log.created_at }}
                </td>
                <td class="py-3 px-4 font-semibold text-slate-900 dark:text-[#F5F5F5] whitespace-nowrap">
                  {{ log.user?.nama || 'System/Seeder' }}
                </td>
                <td class="py-3 px-4 whitespace-nowrap">
                  <span
                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono font-bold border"
                    :class="getActionBadgeClass(log.action)"
                  >
                    {{ log.action }}
                  </span>
                </td>
                <td class="py-3 px-4 font-mono text-teal-600 dark:text-teal-400 whitespace-nowrap">
                  {{ log.table_name }}
                </td>
                <td class="py-3 px-4 font-mono tabular-nums text-slate-700 dark:text-[#B3B3B3] whitespace-nowrap">
                  #{{ log.record_id }}
                </td>
                <td class="py-3 px-4 font-mono tabular-nums text-slate-500 dark:text-[#B3B3B3] whitespace-nowrap">
                  {{ log.ip_address || '127.0.0.1' }}
                </td>
                <td class="py-3 px-4 min-w-72">
                  <details v-if="log.old_values !== null || log.new_values !== null" class="group text-xs">
                    <summary class="cursor-pointer font-semibold text-slate-600 dark:text-[#B3B3B3] hover:text-emerald-600 dark:hover:text-emerald-400 select-none inline-flex items-center gap-1.5">
                      <span>Lihat Perubahan</span>
                      <span
                        v-if="getDiffEntries(log.old_values, log.new_values).length > 0"
                        class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-slate-100 dark:bg-[#1E1E1E] text-slate-500 dark:text-[#858585]"
                      >
                        {{ getDiffEntries(log.old_values, log.new_values).filter((d) => d.changed).length }} field
                      </span>
                    </summary>
                    <div class="mt-2 space-y-2 p-2.5 rounded-lg bg-slate-100 dark:bg-[#181818] border border-slate-200 dark:border-[#1E1E1E] text-[11px]">
                      <!-- Structured Field-by-Field Diff -->
                      <div
                        v-if="getDiffEntries(log.old_values, log.new_values).length > 0"
                        class="overflow-x-auto rounded border border-slate-200 dark:border-[#242424] bg-white dark:bg-[#111111]"
                      >
                        <table class="w-full text-left border-collapse font-mono text-[11px]">
                          <thead class="bg-slate-50 dark:bg-[#161616] text-[10px] text-slate-500 dark:text-[#858585] border-b border-slate-200 dark:border-[#242424]">
                            <tr>
                              <th class="py-1.5 px-2">Field</th>
                              <th class="py-1.5 px-2 text-rose-600 dark:text-rose-400">Sebelum</th>
                              <th class="py-1.5 px-2 text-emerald-600 dark:text-emerald-400">Sesudah</th>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-slate-100 dark:divide-[#1E1E1E]">
                            <tr
                              v-for="entry in getDiffEntries(log.old_values, log.new_values)"
                              :key="entry.key"
                              :class="entry.changed ? 'bg-amber-500/5' : 'opacity-70'"
                            >
                              <td class="py-1.5 px-2 font-semibold text-slate-700 dark:text-slate-200 whitespace-nowrap align-top">
                                {{ entry.key }}
                              </td>
                              <td class="py-1.5 px-2 text-rose-700 dark:text-rose-300 break-all align-top">
                                {{ entry.oldDisplay }}
                              </td>
                              <td class="py-1.5 px-2 text-emerald-700 dark:text-emerald-300 break-all align-top">
                                {{ entry.newDisplay }}
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>

                      <!-- Raw JSON Fallback -->
                      <details
                        :open="getDiffEntries(log.old_values, log.new_values).length === 0"
                        class="font-mono text-[11px]"
                      >
                        <summary class="cursor-pointer text-[10px] font-semibold text-slate-500 dark:text-[#858585] hover:text-slate-700 dark:hover:text-slate-300 select-none">
                          Raw JSON
                        </summary>
                        <div class="mt-1.5 grid grid-cols-1 md:grid-cols-2 gap-2">
                          <div class="p-2 rounded bg-rose-500/5 border border-rose-500/20 overflow-x-auto">
                            <div class="text-[10px] font-semibold text-rose-600 dark:text-rose-400 mb-1">
                              Old values
                            </div>
                            <pre class="text-slate-700 dark:text-[#B3B3B3] whitespace-pre-wrap break-all">{{ formatDiffValue(log.old_values) }}</pre>
                          </div>
                          <div class="p-2 rounded bg-emerald-500/5 border border-emerald-500/20 overflow-x-auto">
                            <div class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 mb-1">
                              New values
                            </div>
                            <pre class="text-slate-700 dark:text-[#B3B3B3] whitespace-pre-wrap break-all">{{ formatDiffValue(log.new_values) }}</pre>
                          </div>
                        </div>
                      </details>
                    </div>
                  </details>
                  <span v-else class="text-[11px] font-mono text-slate-400">-</span>
                </td>
              </tr>
              <tr v-if="logRows.length === 0">
                <td colspan="7" class="py-8 text-center text-slate-500 dark:text-[#B3B3B3]">
                  Tidak ada log aktivitas forensik yang sesuai dengan filter pencarian.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Server-backed Pagination -->
        <div
          v-if="(logs?.last_page ?? 1) > 1 || (logs?.total ?? 0) > 0"
          class="mt-4 pt-4 border-t border-slate-200 dark:border-[#1E1E1E] flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-600 dark:text-[#B3B3B3]"
        >
          <div class="font-mono tabular-nums">
            Menampilkan {{ logs?.from ?? 0 }}–{{ logs?.to ?? 0 }} dari {{ logs?.total ?? 0 }} entri
            (Halaman {{ logs?.current_page ?? 1 }} / {{ logs?.last_page ?? 1 }})
          </div>
          <nav class="flex items-center gap-1 flex-wrap" aria-label="Paginasi Audit Log">
            <button
              type="button"
              :disabled="!logs?.prev_page_url || isNavigating"
              @click="visitPageUrl(logs?.prev_page_url)"
              class="h-8 px-2.5 rounded-lg border border-slate-200 dark:border-[#1E1E1E] bg-slate-50 dark:bg-[#181818] hover:bg-slate-100 dark:hover:bg-[#1E1E1E] disabled:opacity-40 inline-flex items-center gap-1 cursor-pointer"
            >
              <ChevronLeft class="w-3.5 h-3.5" />
              <span>Prev</span>
            </button>
            <template v-for="(link, idx) in pageNumberLinks" :key="idx">
              <span
                v-if="!link.url"
                class="h-8 px-2 inline-flex items-center text-slate-400 select-none"
              >
                {{ link.label }}
              </span>
              <button
                v-else
                type="button"
                :disabled="link.active || isNavigating"
                @click="visitPageUrl(link.url)"
                class="h-8 min-w-8 px-2.5 rounded-lg border font-mono text-[11px] font-semibold transition-colors cursor-pointer"
                :class="
                  link.active
                    ? 'bg-[#171B17] text-white border-[#171B17] dark:bg-[#00D084] dark:text-[#062117] dark:border-[#00D084]'
                    : 'bg-slate-50 dark:bg-[#181818] text-slate-700 dark:text-[#B3B3B3] border-slate-200 dark:border-[#1E1E1E] hover:bg-slate-100 dark:hover:bg-[#1E1E1E]'
                "
              >
                {{ link.label }}
              </button>
            </template>
            <button
              type="button"
              :disabled="!logs?.next_page_url || isNavigating"
              @click="visitPageUrl(logs?.next_page_url)"
              class="h-8 px-2.5 rounded-lg border border-slate-200 dark:border-[#1E1E1E] bg-slate-50 dark:bg-[#181818] hover:bg-slate-100 dark:hover:bg-[#1E1E1E] disabled:opacity-40 inline-flex items-center gap-1 cursor-pointer"
            >
              <span>Next</span>
              <ChevronRight class="w-3.5 h-3.5" />
            </button>
          </nav>
        </div>
      </section>

      <!-- RAW CONTRACT PROPS INSPECTOR (DEV ONLY, COLLAPSED BY DEFAULT) -->
      <section v-if="isDev" class="bg-white dark:bg-[#111111] border border-slate-200 dark:border-[#1E1E1E] rounded-xl p-4 shadow-sm">
        <div class="flex items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <Terminal class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
            <span class="font-mono text-xs font-bold text-slate-700 dark:text-slate-200">
              TERMINAL HANDSHAKE PROPS AUDIT LOGS
            </span>
          </div>
          <button
            type="button"
            @click="showRaw = !showRaw"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-[#181818] dark:hover:bg-[#1E1E1E] text-slate-700 dark:text-[#F5F5F5] border border-slate-200 dark:border-[#1E1E1E] transition-colors"
          >
            <span>{{ showRaw ? 'Sembunyikan JSON' : 'Tampilkan Full JSON Props' }}</span>
            <ChevronDown class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180': showRaw }" />
          </button>
        </div>
        <pre
          v-if="isDev && showRaw"
          class="mt-3 p-4 rounded-lg bg-[#090909] text-sky-300 font-mono text-[11px] leading-relaxed max-h-80 overflow-auto border border-[#1E1E1E]"
        >{{ sanitizedRawProps }}</pre>
      </section>
    </main>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import ThemeToggle from '@/components/ternakverse/ThemeToggle.vue'
import {
  FileSearch,
  ArrowLeft,
  LayoutDashboard,
  ShieldAlert,
  Search,
  Terminal,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
} from 'lucide-vue-next'

interface AuditFilterProps {
  search?: string
  action?: string
  module?: string
}

interface PaginationLink {
  url: string | null
  label: string
  active: boolean
}

interface DiffEntry {
  key: string
  oldDisplay: string
  newDisplay: string
  changed: boolean
}

const props = defineProps<{
  logs: any
  filters?: AuditFilterProps
  auth?: any
  flash?: any
  appName?: string
}>()

const page = usePage()
const isDev = import.meta.env.DEV

const portalUrls = computed(() => {
  const raw = (page.props as { portal_urls?: Record<string, string> } | undefined)?.portal_urls
  return {
    admin: raw?.admin || '/p/tv-8f4a2c/ruang',
    dinas: raw?.dinas || '/p/tv-8f4a2c/peta',
    audit: raw?.audit || '/p/tv-8f4a2c/audit',
  }
})

const showRaw = ref(false)
const isNavigating = ref(false)
const searchQuery = ref(props.filters?.search ?? '')
const selectedAction = ref<string>(
  props.filters?.action ? props.filters.action.toUpperCase() : 'ALL'
)
const selectedModule = ref<string>(props.filters?.module ?? '')

const sanitizedRawProps = computed(() => {
  const safe: Record<string, unknown> = { ...props }
  if ('csrf_token' in safe) {
    safe.csrf_token = '[REDACTED]'
  }
  return JSON.stringify(safe, null, 2)
})

const actionFilters = [
  { key: 'ALL', label: 'SEMUA' },
  { key: 'CREATE', label: 'CREATE' },
  { key: 'UPDATE', label: 'UPDATE' },
  { key: 'DELETE', label: 'DELETE' },
  { key: 'CONFIG_CHANGE', label: 'CONFIG_CHANGE' },
  { key: 'UAT_*', label: 'UAT_*' },
  { key: 'LOGIN*', label: 'LOGIN*' },
] as const

const moduleOptions = [
  'populasi_ternak',
  'produksi_ternak',
  'kasus_penyakit',
  'fasilitas_rph',
  'komoditas',
  'penyakit',
  'users',
  'thematic_intervals',
  'system_settings',
  'ip_access_rules',
  'sessions',
  'cache',
  'uat_responses',
]

const logRows = computed<any[]>(() => props.logs?.data ?? [])

const hasActiveFilters = computed(
  () =>
    searchQuery.value.trim() !== '' ||
    selectedAction.value !== 'ALL' ||
    selectedModule.value !== ''
)

const pageNumberLinks = computed<PaginationLink[]>(() => {
  const links: PaginationLink[] = props.logs?.links ?? []
  if (links.length <= 2) return []
  return links.slice(1, -1)
})

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null
let suppressSearchWatch = false

function clearSearchDebounce(): void {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

function applyFilters(pageNumber?: number): void {
  clearSearchDebounce()
  const query: Record<string, string | number> = {}
  const trimmedSearch = searchQuery.value.trim()
  if (trimmedSearch !== '') {
    query.search = trimmedSearch
  }
  if (selectedAction.value !== 'ALL') {
    query.action = selectedAction.value
  }
  if (selectedModule.value !== '') {
    query.module = selectedModule.value
  }
  if (pageNumber && pageNumber > 1) {
    query.page = pageNumber
  }

  router.get(portalUrls.value.audit, query, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => {
      isNavigating.value = true
    },
    onFinish: () => {
      isNavigating.value = false
    },
  })
}

function selectAction(actionKey: string): void {
  selectedAction.value = actionKey
  applyFilters(1)
}

function triggerImmediateSearch(): void {
  applyFilters(1)
}

function resetFilters(): void {
  clearSearchDebounce()
  if (searchQuery.value !== '') {
    suppressSearchWatch = true
    searchQuery.value = ''
  }
  selectedAction.value = 'ALL'
  selectedModule.value = ''
  applyFilters(1)
}

function visitPageUrl(url: string | null | undefined): void {
  if (!url) return
  clearSearchDebounce()
  router.get(
    url,
    {},
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onStart: () => {
        isNavigating.value = true
      },
      onFinish: () => {
        isNavigating.value = false
      },
    }
  )
}

watch(searchQuery, (newVal, oldVal) => {
  if (suppressSearchWatch) {
    suppressSearchWatch = false
    return
  }
  if (newVal === oldVal) return
  clearSearchDebounce()
  searchDebounceTimer = setTimeout(() => {
    applyFilters(1)
  }, 350)
})

onBeforeUnmount(() => {
  clearSearchDebounce()
})

function getActionBadgeClass(action: string): string {
  if (action.startsWith('UAT_')) {
    return 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border-indigo-500/30'
  }
  if (action.startsWith('LOGIN')) {
    return 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/30'
  }
  switch (action) {
    case 'CREATE':
      return 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/30'
    case 'UPDATE':
      return 'bg-teal-500/10 text-teal-700 dark:text-teal-300 border-teal-500/30'
    case 'DELETE':
      return 'bg-rose-500/10 text-rose-700 dark:text-rose-400 border-rose-500/30'
    case 'CONFIG_CHANGE':
      return 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30'
    default:
      return 'bg-slate-500/10 text-slate-700 dark:text-slate-300 border-slate-500/30'
  }
}

function parsePlainObject(val: unknown): Record<string, unknown> | null {
  if (val === null || val === undefined) return null
  if (typeof val === 'string') {
    const trimmed = val.trim()
    if (!trimmed.startsWith('{')) return null
    try {
      const parsed = JSON.parse(trimmed)
      if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
        return parsed as Record<string, unknown>
      }
      return null
    } catch {
      return null
    }
  }
  if (typeof val === 'object' && !Array.isArray(val)) {
    return val as Record<string, unknown>
  }
  return null
}

function formatFieldCell(val: unknown): string {
  if (val === undefined) return '—'
  if (val === null) return 'null'
  if (typeof val === 'boolean') return val ? 'true' : 'false'
  if (typeof val === 'number' || typeof val === 'string') return String(val)
  try {
    return JSON.stringify(val)
  } catch {
    return String(val)
  }
}

function getDiffEntries(oldVal: unknown, newVal: unknown): DiffEntry[] {
  const oldObj = parsePlainObject(oldVal)
  const newObj = parsePlainObject(newVal)
  if (!oldObj && !newObj) return []

  const keys = Array.from(
    new Set([
      ...(oldObj ? Object.keys(oldObj) : []),
      ...(newObj ? Object.keys(newObj) : []),
    ])
  )

  return keys.map((key) => {
    const before = oldObj ? oldObj[key] : undefined
    const after = newObj ? newObj[key] : undefined
    let changed = false
    try {
      changed = JSON.stringify(before) !== JSON.stringify(after)
    } catch {
      changed = before !== after
    }
    return {
      key,
      oldDisplay: formatFieldCell(before),
      newDisplay: formatFieldCell(after),
      changed,
    }
  })
}

function formatDiffValue(val: any): string {
  if (val === null || val === undefined) return 'null'
  if (typeof val === 'string') return val
  try {
    return JSON.stringify(val, null, 2)
  } catch {
    return String(val)
  }
}
</script>

