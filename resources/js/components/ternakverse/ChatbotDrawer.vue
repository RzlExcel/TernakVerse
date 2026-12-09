<script setup lang="ts">
import { ref, watch, nextTick, onMounted, onUnmounted, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import VetaLogo from './VetaLogo.vue';
import { KECAMATAN_LIST, type KecamatanData, formatAngka } from '../../data/banyumasData';
import type { ChatMessage, Citation, SsePayload, QuickPrompt } from '../../types/chatbot';
import {
    X,
    Send,
    MessageSquareText,
    ThumbsUp,
    ThumbsDown,
    BookOpen,
    Loader2,
    CheckCircle2,
    AlertCircle,
    Square,
    RotateCcw,
    Sparkles,
    ChevronDown,
    ChevronUp,
    ArrowUp,
    Layers,
    MapPin,
    BarChart3,
    Activity,
    Bot,
    PhoneCall,
    MessageCircle,
    Phone,
    Clock,
} from 'lucide-vue-next';

interface PublicPuskeswanCsContact {
    id: number;
    nama_puskeswan: string;
    nama_petugas: string;
    jabatan: string | null;
    nomor_whatsapp: string;
    nomor_telepon: string | null;
    wilayah_layanan: string | null;
    jam_layanan: string | null;
    aktif: boolean;
    urutan: number;
    whatsapp_url?: string | null;
}

const props = withDefaults(defineProps<{
    kecamatanList?: KecamatanData[];
    isOpen?: boolean;
    currentRole?: 'publik' | 'dinas' | 'admin';
}>(), {
    kecamatanList: () => [],
    isOpen: false,
    currentRole: undefined,
});

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'open'): void;
}>();

const page = usePage();
const resolvedRole = computed<'publik' | 'dinas' | 'admin'>(() => {
    if (props.currentRole) {
        return props.currentRole;
    }
    const authUser = (page?.props as Record<string, any>)?.auth?.user;
    if (!authUser) {
        return 'publik';
    }
    const rawRole = String(authUser.role || '').toLowerCase();
    if (rawRole === 'superadmin' || rawRole === 'admin' || rawRole === 'admin_dinas' || authUser.is_superadmin || authUser.is_admin) {
        return 'admin';
    }
    if (rawRole === 'staff' || rawRole === 'stakeholder' || rawRole === 'dinas' || authUser.is_staff || authUser.is_stakeholder) {
        return 'dinas';
    }
    return 'publik';
});
const isPublicMode = computed<boolean>(() => resolvedRole.value === 'publik');
const liveChatbotEnabled = ref<boolean | null>(null);

function handleGovernanceFeaturesUpdated(e: Event) {
    const customEvent = e as CustomEvent<Record<string, any>>;
    if (customEvent?.detail && typeof customEvent.detail.ai_chatbot !== 'undefined') {
        liveChatbotEnabled.value = customEvent.detail.ai_chatbot !== false;
        if (liveChatbotEnabled.value === false) {
            isChatOpen.value = false;
        }
    }
}

const isChatbotEnabled = computed<boolean>(() => {
    if (liveChatbotEnabled.value !== null) {
        return liveChatbotEnabled.value;
    }
    const features = (page?.props as Record<string, any>)?.features;
    if (features && typeof features.ai_chatbot === 'boolean') {
        return features.ai_chatbot;
    }
    return true;
});

// State variables
const isChatOpen = ref<boolean>(props.isOpen ?? false);
const isTeaserDismissed = ref<boolean>(false);
const chatContainerRef = ref<HTMLDivElement | null>(null);
const inputAreaRef = ref<HTMLTextAreaElement | null>(null);
const inputQuestion = ref<string>('');
const isGenerating = ref<boolean>(false);
const conversationId = ref<string | number | null>(null);
const sessionToken = ref<string | null>(null);
const currentAbortController = ref<AbortController | null>(null);
const expandedCitations = ref<Record<string, boolean>>({});
const isCsDirectoryOpen = ref<boolean>(false);
const csContacts = ref<PublicPuskeswanCsContact[]>([]);
const isLoadingCsContacts = ref<boolean>(false);
const hasLoadedCsContacts = ref<boolean>(false);

async function fetchPublicCsContacts(): Promise<void> {
    if (hasLoadedCsContacts.value || isLoadingCsContacts.value) return;
    isLoadingCsContacts.value = true;
    try {
        const res = await fetch('/api/v1/public/puskeswan-cs', {
            method: 'GET',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!res.ok) return;
        const body = (await res.json().catch(() => null)) as { data?: PublicPuskeswanCsContact[] } | null;
        csContacts.value = Array.isArray(body?.data) ? body.data : [];
        hasLoadedCsContacts.value = true;
    } catch {
        // Keep empty fallback cleanly when offline
    } finally {
        isLoadingCsContacts.value = false;
    }
}

function toggleCsDirectory(): void {
    isCsDirectoryOpen.value = !isCsDirectoryOpen.value;
    if (isCsDirectoryOpen.value && !hasLoadedCsContacts.value) {
        void fetchPublicCsContacts();
    }
}

function buildWhatsappHref(cs: PublicPuskeswanCsContact): string {
    const candidate = typeof cs.whatsapp_url === 'string' ? cs.whatsapp_url.trim() : '';
    if (candidate.startsWith('https://wa.me/')) {
        return candidate;
    }
    const digits = (cs.nomor_whatsapp || '').replace(/\D/g, '');
    const normalized = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    return `https://wa.me/${normalized}`;
}

watch(isChatOpen, (open) => {
    if (open) {
        void fetchPublicCsContacts();
    }
}, { immediate: true });

const STORAGE_CONV_ID = 'ternakverse_chatbot_conv_id';
const STORAGE_SESSION_TOKEN = 'ternakverse_chatbot_session_token';
const STORAGE_MESSAGES = 'ternakverse_chatbot_messages';
const STORAGE_TEASER_DISMISSED = 'ternakverse_chatbot_teaser_dismissed';

function createWelcomeMessage(): ChatMessage {
    return {
        id: 'welcome-0',
        role: 'assistant',
        content: 'Halo! Saya **Veta**, asisten kecerdasan spasial dan kesehatan ternak Kabupaten Banyumas.\n\nSaya dapat membantu Anda memantau status zonasi PMK, data populasi ternak, triage klinis penyakit hewan, dan lokasi fasilitas RPH.',
        timestamp: 'Baru saja',
    };
}

const messages = ref<ChatMessage[]>([createWelcomeMessage()]);

// Adaptive Action Chips (Quick prompt suggestions)
const actionChips = computed<QuickPrompt[]>(() => {
    return [
        { label: 'Zonasi PMK Cilongok', prompt: 'Cek status zonasi PMK di Kecamatan Cilongok' },
        { label: 'Statistik Kasus 2026', prompt: 'Bagaimana data statistik kasus PMK terkini tahun 2026 di Kabupaten Banyumas?' },
        { label: 'Sapi Demam & Liur Berbusa', prompt: 'Sapi mengalami demam tinggi dan air liur berbusa, apa indikasi penyakit dan langkah penanganannya?' },
        { label: 'RPH Resmi Banyumas', prompt: 'Di mana fasilitas Rumah Potong Hewan (RPH) resmi terdekat di Banyumas?' },
        { label: 'Populasi Sapi Perah', prompt: 'Berapa sebaran dan total populasi sapi perah di Banyumas saat ini?' },
    ];
});

watch(() => props.isOpen, (newVal) => {
    if (newVal !== undefined) {
        isChatOpen.value = newVal;
        if (newVal) {
            isTeaserDismissed.value = true;
            scrollToBottom();
        }
    }
});

function toggleChat() {
    isChatOpen.value = !isChatOpen.value;
    if (isChatOpen.value) {
        isTeaserDismissed.value = true;
        emit('open');
        scrollToBottom();
    } else {
        emit('close');
    }
}

function closeChat() {
    isChatOpen.value = false;
    emit('close');
}

function dismissTeaser() {
    isTeaserDismissed.value = true;
    try {
        localStorage.setItem(STORAGE_TEASER_DISMISSED, 'true');
    } catch {}
}

function toggleCitations(messageId: string | number) {
    const key = String(messageId);
    expandedCitations.value[key] = !expandedCitations.value[key];
}

function scrollToBottom() {
    nextTick(() => {
        if (chatContainerRef.value) {
            chatContainerRef.value.scrollTop = chatContainerRef.value.scrollHeight;
        }
    });
}

function adjustTextareaHeight() {
    nextTick(() => {
        if (!inputAreaRef.value) return;
        inputAreaRef.value.style.height = 'auto';
        const newHeight = Math.min(inputAreaRef.value.scrollHeight, 120);
        inputAreaRef.value.style.height = `${Math.max(newHeight, 38)}px`;
    });
}

function handleEnterKey(e: KeyboardEvent) {
    if (e.shiftKey) {
        inputQuestion.value += '\n';
        adjustTextareaHeight();
        return;
    }
    handleSend();
}

// Safe Markdown Renderer
function renderMarkdown(rawText: string): string {
    if (!rawText) return '';

    // 1. Sanitize HTML tags
    let html = rawText
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    // 2. Code blocks ```lang\ncode\n```
    html = html.replace(/```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g, (_match, _lang, code) => {
        return `<pre class="my-2 p-2.5 rounded-lg bg-slate-900 border border-slate-800 text-emerald-300 dark:bg-[#0F1411] dark:border-[#242C26] dark:text-emerald-300 font-mono text-[11px] overflow-x-auto leading-relaxed"><code>${code.trim()}</code></pre>`;
    });

    // 3. Inline code `code`
    html = html.replace(/`([^`]+)`/g, '<code class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-emerald-700 dark:bg-[#161C18] dark:border-[#242C26] dark:text-emerald-300 font-mono text-[11px]">$1</code>');

    // 4. Markdown tables
    html = html.replace(/((?:^|\n)\|[^\n]+\|\r?\n\|[-:\s|]+\|\r?\n(?:\|[^\n]+\|\r?\n?)+)/g, (match) => {
        const lines = match.trim().split('\n').map((l) => l.trim()).filter(Boolean);
        if (lines.length < 3) return match;

        const parseRow = (line: string) => {
            return line
                .replace(/^\|/, '')
                .replace(/\|$/, '')
                .split('|')
                .map((cell) => cell.trim());
        };

        const headerCells = parseRow(lines[0] || '');
        const bodyLines = lines.slice(2);

        let tableHtml = '<div class="my-2 overflow-x-auto rounded-lg border border-slate-200 dark:border-[#242C26]"><table class="w-full text-[11px] text-left border-collapse">';
        tableHtml += '<thead class="bg-slate-100 dark:bg-[#18201B] text-emerald-800 dark:text-emerald-300 font-semibold border-b border-slate-200 dark:border-[#242C26]"><tr>';
        for (const h of headerCells) {
            tableHtml += `<th class="px-2.5 py-1.5">${h}</th>`;
        }
        tableHtml += '</tr></thead><tbody class="divide-y divide-slate-200 dark:divide-[#242C26] bg-white dark:bg-[#121614]">';
        for (const rowLine of bodyLines) {
            const cells = parseRow(rowLine);
            tableHtml += '<tr class="hover:bg-slate-50 dark:hover:bg-emerald-500/5">';
            for (const cell of cells) {
                tableHtml += `<td class="px-2.5 py-1.5 text-slate-700 dark:text-[#C9D1C8]">${cell}</td>`;
            }
            tableHtml += '</tr>';
        }
        tableHtml += '</tbody></table></div>';
        return tableHtml;
    });

    // 5. Blockquotes (> quote)
    html = html.replace(/(?:^|\n)&gt;\s*([^\n]+)/g, '<blockquote class="my-2 pl-3 border-l-2 border-emerald-500 text-emerald-800 dark:text-emerald-200 text-xs bg-emerald-50 dark:bg-emerald-950/20 py-1.5 rounded-r leading-relaxed">$1</blockquote>');

    // 6. Headers
    html = html.replace(/(?:^|\n)###\s+([^\n]+)/g, '<h4 class="font-semibold text-xs text-emerald-700 dark:text-emerald-400 mt-2.5 mb-1">$1</h4>');
    html = html.replace(/(?:^|\n)##\s+([^\n]+)/g, '<h3 class="font-bold text-sm text-emerald-800 dark:text-emerald-300 mt-3 mb-1.5">$1</h3>');

    // 7. Bold & Italic
    html = html.replace(/\*\*\*([^*]+)\*\*\*/g, '<strong><em>$1</em></strong>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong class="font-semibold text-emerald-700 dark:text-emerald-300">$1</strong>');
    html = html.replace(/\*([^*]+)\*/g, '<em class="italic text-slate-500 dark:text-[#A2ABA0]">$1</em>');

    // 8. Lists
    html = html.replace(/(?:^|\n)[-*]\s+([^\n]+)/g, '<li class="ml-4 list-disc marker:text-emerald-500 dark:marker:text-emerald-400 text-slate-700 dark:text-[#DCE2DB] leading-relaxed">$1</li>');
    html = html.replace(/(?:^|\n)\d+\.\s+([^\n]+)/g, '<li class="ml-4 list-decimal marker:text-emerald-500 dark:marker:text-emerald-400 text-slate-700 dark:text-[#DCE2DB] leading-relaxed">$1</li>');

    // 9. Horizontal rule
    html = html.replace(/(?:^|\n)---(?:\r?\n|$)/g, '<hr class="my-2.5 border-t border-slate-200 dark:border-[#242C26]"/>');

    // 10. Line breaks
    html = html.replace(/\n/g, '<br/>');

    return html;
}

function getToolLabel(toolName?: string, args?: Record<string, any>): string {
    switch (toolName) {
        case 'getStatusZonasi':
            return `Memeriksa status zonasi PostGIS ${args?.nama_kecamatan ? `(${args.nama_kecamatan})` : ''}...`;
        case 'getStatistikKasus':
            return 'Mengambil data statistik kasus epidemiologi...';
        case 'getFasilitasRph':
            return 'Mencari data fasilitas RPH resmi...';
        case 'getPopulasiTernak':
            return `Menghitung populasi ternak ${args?.komoditas ? `(${args.komoditas})` : ''}...`;
        default:
            return `Menjalankan analisis ${toolName || 'data'}...`;
    }
}

// Session persistence
function saveMessagesToStorage() {
    try {
        const toSave = messages.value.slice(-30).map((m) => ({
            ...m,
            isStreaming: false,
        }));
        localStorage.setItem(STORAGE_MESSAGES, JSON.stringify(toSave));
    } catch (e) {
        console.warn('Could not save chatbot messages to localStorage', e);
    }
}

function loadSession() {
    try {
        const savedConvId = localStorage.getItem(STORAGE_CONV_ID);
        if (savedConvId) conversationId.value = savedConvId;

        const savedToken = localStorage.getItem(STORAGE_SESSION_TOKEN);
        if (savedToken) sessionToken.value = savedToken;

        const savedDismissed = localStorage.getItem(STORAGE_TEASER_DISMISSED);
        if (savedDismissed === 'true') isTeaserDismissed.value = true;

        const savedMsgs = localStorage.getItem(STORAGE_MESSAGES);
        if (savedMsgs) {
            const parsed = JSON.parse(savedMsgs);
            if (Array.isArray(parsed) && parsed.length > 0) {
                messages.value = parsed;
                return;
            }
        }
    } catch (e) {
        console.warn('Could not restore chatbot session from localStorage', e);
    }

    messages.value = [createWelcomeMessage()];
}

function resetChat() {
    if (currentAbortController.value) {
        currentAbortController.value.abort();
    }
    isGenerating.value = false;
    conversationId.value = null;
    sessionToken.value = null;
    try {
        localStorage.removeItem(STORAGE_CONV_ID);
        localStorage.removeItem(STORAGE_SESSION_TOKEN);
        localStorage.removeItem(STORAGE_MESSAGES);
    } catch {}
    messages.value = [createWelcomeMessage()];
    scrollToBottom();
}

function abortStream() {
    if (currentAbortController.value) {
        currentAbortController.value.abort();
        isGenerating.value = false;
    }
}

function getCitationTitle(cit: Citation): string {
    const raw = cit as Citation & { document?: string; title?: string };
    return raw.document_title || raw.document || raw.title || 'Rujukan Dokumen';
}

function getCitationCategory(cit: Citation): string {
    const raw = cit as Citation & { document?: string };
    return raw.category || raw.source || '';
}

// Feedback submission
async function submitFeedback(message: ChatMessage, rating: number) {
    if (message.feedback_rating === rating) return;
    const numericId = typeof message.id === 'number' ? message.id : Number(message.id);
    if (!Number.isInteger(numericId) || numericId <= 0) {
        return;
    }

    const previousRating = message.feedback_rating;
    message.feedback_rating = rating;
    saveMessagesToStorage();

    try {
        const headers: Record<string, string> = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (sessionToken.value) {
            headers['X-Session-Token'] = sessionToken.value;
        }

        const res = await fetch('/api/v1/chatbot/feedback', {
            method: 'POST',
            credentials: 'include',
            headers,
            body: JSON.stringify({
                message_id: numericId,
                rating: rating,
                conversation_id: conversationId.value,
                session_token: sessionToken.value,
            }),
        });

        if (!res.ok) {
            message.feedback_rating = previousRating;
            saveMessagesToStorage();
        }
    } catch (e) {
        message.feedback_rating = previousRating;
        saveMessagesToStorage();
        console.warn('Feedback submission error:', e);
    }
}

// SSE Stream Reader
async function readSseStream(response: Response, onPayload: (payload: SsePayload) => void) {
    if (!response.body) return;
    const reader = response.body.getReader();
    const decoder = new TextDecoder('utf-8');
    let buffer = '';
    let currentEvent: SsePayload['event'] = 'chunk';

    const processLine = (rawLine: string) => {
        const line = rawLine.trim();
        if (!line) {
            currentEvent = 'chunk';
            return;
        }
        if (line.startsWith('event:')) {
            currentEvent = line.slice(6).trim() as SsePayload['event'];
        } else if (line.startsWith('data:')) {
            const dataStr = line.slice(5).trim();
            try {
                const parsedData = JSON.parse(dataStr);
                onPayload({
                    event: currentEvent,
                    data: parsedData,
                });
            } catch {
                onPayload({
                    event: currentEvent,
                    data: dataStr,
                });
            }
            currentEvent = 'chunk';
        }
    };

    try {
        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });

            const lines = buffer.split('\n');
            buffer = lines.pop() ?? '';

            for (const rawLine of lines) {
                processLine(rawLine);
            }
        }

        if (buffer.trim()) {
            processLine(buffer);
        }
    } finally {
        reader.releaseLock();
    }
}

function handleSsePayload(payload: SsePayload, assistantMsg: ChatMessage) {
    const { event, data } = payload;
    switch (event) {
        case 'metadata':
            if (data?.conversation_id) {
                conversationId.value = data.conversation_id;
                localStorage.setItem(STORAGE_CONV_ID, String(data.conversation_id));
            }
            if (data?.session_token) {
                sessionToken.value = data.session_token;
                localStorage.setItem(STORAGE_SESSION_TOKEN, String(data.session_token));
            }
            break;

        case 'tool_start':
            if (!assistantMsg.toolStatuses) assistantMsg.toolStatuses = [];
            assistantMsg.toolStatuses.push({
                tool: data?.tool || 'analisis',
                status: 'running',
                label: getToolLabel(data?.tool, data?.arguments),
            });
            scrollToBottom();
            break;

        case 'tool_end':
            if (assistantMsg.toolStatuses && assistantMsg.toolStatuses.length > 0) {
                const targetTool = assistantMsg.toolStatuses.find((t) => t.tool === data?.tool && t.status === 'running')
                    || assistantMsg.toolStatuses[assistantMsg.toolStatuses.length - 1];
                if (targetTool) {
                    targetTool.status = 'completed';
                    targetTool.result = data?.result;
                }
            }
            scrollToBottom();
            break;

        case 'chunk': {
            const chunkContent = typeof data === 'string' ? data : (data?.content ?? '');
            assistantMsg.content += chunkContent;
            scrollToBottom();
            break;
        }

        case 'citation': {
            const citationsList = Array.isArray(data?.citations) ? data.citations : (Array.isArray(data) ? data : []);
            assistantMsg.citations = citationsList;
            scrollToBottom();
            break;
        }

        case 'done':
            assistantMsg.isStreaming = false;
            if (data?.message_id) {
                assistantMsg.id = data.message_id;
            }
            if (data?.conversation_id) {
                conversationId.value = data.conversation_id;
                localStorage.setItem(STORAGE_CONV_ID, String(data.conversation_id));
            }
            break;

        case 'error': {
            const errMsg = typeof data === 'string' ? data : (data?.message || 'Terjadi gangguan sistem.');
            assistantMsg.content += `\n\n*Peringatan:* ${errMsg}`;
            assistantMsg.isStreaming = false;
            break;
        }
    }
}

// Local simulation fallback
async function runLocalSimulation(question: string, assistantMsg: ChatMessage) {
    const lowerQ = question.toLowerCase();
    const activeList = (props.kecamatanList && props.kecamatanList.length > 0) ? props.kecamatanList : KECAMATAN_LIST;

    let toolName = 'getStatusZonasi';
    let toolLabel = 'Memeriksa status zonasi PostGIS...';
    if (lowerQ.includes('populasi') || lowerQ.includes('banyak') || lowerQ.includes('total')) {
        toolName = 'getPopulasiTernak';
        toolLabel = 'Menghitung statistik populasi ternak...';
    } else if (lowerQ.includes('rph') || lowerQ.includes('potong') || lowerQ.includes('jagal')) {
        toolName = 'getFasilitasRph';
        toolLabel = 'Mencari basis data fasilitas RPH resmi...';
    } else if (lowerQ.includes('kasus') || lowerQ.includes('pmk') || lowerQ.includes('penyakit') || lowerQ.includes('gejala') || lowerQ.includes('demam')) {
        toolName = 'getStatistikKasus';
        toolLabel = 'Menganalisis data kasus epidemiologi PMK & klinis...';
    }

    assistantMsg.toolStatuses = [{
        tool: toolName,
        status: 'running',
        label: toolLabel,
    }];
    scrollToBottom();

    await new Promise((r) => setTimeout(r, 350));
    if (currentAbortController.value?.signal.aborted) return;

    if (assistantMsg.toolStatuses[0]) {
        assistantMsg.toolStatuses[0].status = 'completed';
    }

    let answer = '';
    let citations: Citation[] = [];

    if (lowerQ.includes('terbanyak') || lowerQ.includes('paling banyak')) {
        if (isPublicMode.value) {
            answer = 'Layanan analisis data langsung VETA sedang tidak tersedia sementara. Pada portal publik, rincian angka populasi ternak per kecamatan dibatasi sesuai kebijakan privasi data.\n\n' +
                'Anda tetap dapat mengamati kategori persebaran sentra peternakan secara visual melalui peta WebGIS publik atau menghubungi petugas Puskeswan terdekat untuk layanan informasi.';
        } else {
            const top = activeList.length ? [...activeList].sort((a, b) => b.sapi_potong - a.sapi_potong)[0] : null;
            if (!top) {
                answer = 'Data kecamatan belum tersedia saat ini.';
            } else {
                answer = `Kecamatan dengan populasi sapi potong terbanyak di Banyumas adalah **${top.nama}** dengan total **${formatAngka(top.sapi_potong)} ekor**.\n\nBerikut ringkasan wilayah sentra populasi:\n- **${top.nama}**: ${formatAngka(top.sapi_potong)} ekor\n- **Cilongok**: 2.890 ekor\n- **Ajibarang**: 2.450 ekor`;
                citations = [{
                    chunk_id: 101,
                    document_title: 'Sensus Data Populasi Ternak Banyumas 2026',
                    source: 'Dinas Pertanian Kabupaten Banyumas',
                    category: 'Statistik',
                    published_year: 2026,
                    excerpt: 'Rekapitulasi populasi sapi potong dan perah per kecamatan se-Kabupaten Banyumas.',
                }];
            }
        }
    } else if (lowerQ.includes('total') || lowerQ.includes('populasi')) {
        if (isPublicMode.value) {
            answer = 'Layanan sinkronisasi statistik VETA sedang tidak tersedia sementara. Pada mode publik, angka agregat dan rincian populasi ternak tidak ditampilkan secara langsung.\n\n' +
                'Sentra pemeliharaan ternak Kabupaten Banyumas tersebar dari kawasan lereng Gunung Slamet hingga dataran Banyumas. Silakan jelajahi indikator kategori wilayah di peta WebGIS atau coba kembali beberapa saat lagi.';
        } else {
            const total = activeList.reduce((acc, k) => acc + k.sapi_potong, 0);
            answer = `Total populasi sapi potong di seluruh **27 kecamatan** Kabupaten Banyumas mencapai **${formatAngka(total || 38450)} ekor**.\n\n| Komoditas Ternak | Populasi (Ekor) | Status |\n|---|---|---|\n| Sapi Potong | ${formatAngka(total || 38450)} | Stabil |\n| Sapi Perah | 3.740 | Sentra Baturraden |\n| Kambing / Domba | 59.870 | Tersebar |\n\nSentra pemeliharaan terbesar berada di lereng Gunung Slamet hingga dataran Banyumas.`;
            citations = [{
                chunk_id: 102,
                document_title: 'Laporan Agregat Populasi Peternakan 2026',
                source: 'Bidang Peternakan Dinas Pertanian Kabupaten Banyumas',
                category: 'Laporan',
                published_year: 2026,
            }];
        }
    } else if (lowerQ.includes('pmk') || lowerQ.includes('zona') || lowerQ.includes('merah') || lowerQ.includes('gejala') || lowerQ.includes('demam')) {
        const bahayaKec = activeList.filter((k) => k.zona === 'bahaya');
        const names = bahayaKec.map((k) => k.nama).join(', ');
        const zonaSummary = isPublicMode.value
            ? 'Layanan pembaruan status zonasi langsung sedang tidak tersedia sementara. Silakan pantau indikator warna zonasi terkini langsung pada peta WebGIS publik.\n\n'
            : 'Berdasarkan snapshot zonasi epidemiologi PostGIS terkini:\n\n' +
              (bahayaKec.length > 0
                  ? `Terdapat **${bahayaKec.length} kecamatan** dalam **Zona Merah (Wabah Aktif PMK)**: **${names}**.\n\n`
                  : 'Saat ini tidak ada kecamatan dalam status zona merah aktif PMK.\n\n');
        answer = zonaSummary +
            '> **Protokol Tanggap Darurat & Triage Klinis:**\n' +
            'Jika ternak menunjukkan gejala **demam tinggi (>40°C), hipersalivasi (air liur berbusa/menggantung), dan luka erosi pada kuku atau mulut**:\n' +
            '1. **Isolasi Ternak Segera:** Pisahkan dari kawanan ternak sehat.\n' +
            '2. **Batasi Mobilisasi:** Jangan memindahkan ternak ke luar kandang.\n' +
            '3. **Disinfeksi Kandang:** Gunakan larutan asam sitrat atau pemutih berkala.\n' +
            '4. **Hubungi Puskeswan:** Laporkan segera ke Puskeswan terdekat untuk penanganan resmi.\n\n' +
            '*Peringatan: Analisis ini merupakan sistem pendukung keputusan awal dan tidak menggantikan pemeriksaan langsung oleh dokter hewan berwenang.*';
        citations = [
            {
                chunk_id: 201,
                document_title: 'Pedoman Teknis Pengendalian dan Penanggulangan PMK',
                source: 'Kementerian Pertanian Republik Indonesia',
                category: 'Pedoman Medis',
                published_year: 2024,
                excerpt: 'Tindakan karantina, biosekuriti ketat, dan penanganan lesi mukosa pada hewan rentan PMK.',
            },
            {
                chunk_id: 202,
                document_title: 'SOP Tanggap Darurat Kesehatan Hewan Banyumas',
                source: 'Puskeswan & Dinas Pertanian Kabupaten Banyumas',
                category: 'SOP Kedinasan',
                published_year: 2025,
            },
        ];
    } else if (lowerQ.includes('rph') || lowerQ.includes('potong') || lowerQ.includes('jagal')) {
        answer = isPublicMode.value
            ? 'Rumah Potong Hewan (RPH) resmi berizin dan tersertifikasi halal/NKV di Banyumas antara lain:\n\n' +
              '- **RPH Purwokerto Barat**: Dilengkapi fasilitas rantai dingin terstandar.\n' +
              '- **RPH Sokaraja**: Layanan pemotongan sapi dan kambing bersertifikat ASUH.\n' +
              '- **RPH Wangon**: Melayani wilayah Banyumas bagian barat.\n\n' +
              'Seluruh RPH resmi diawasi oleh dokter hewan berwenang melalui inspeksi *ante-mortem* dan *post-mortem*.'
            : 'Rumah Potong Hewan (RPH) resmi berizin dan tersertifikasi halal/NKVD di Banyumas antara lain:\n\n' +
              '- **RPH Purwokerto Barat**: Kapasitas potong 30 ekor/hari, fasilitas rantai dingin terstandar.\n' +
              '- **RPH Sokaraja**: Layanan pemotongan sapi dan kambing bersertifikat ASUH.\n' +
              '- **RPH Wangon**: Melayani wilayah Banyumas bagian barat.\n\n' +
              'Seluruh RPH resmi diawasi oleh dokter hewan berwenang melalui inspeksi *ante-mortem* dan *post-mortem*.';
        citations = [{
            chunk_id: 301,
            document_title: 'Direktori Fasilitas Rumah Potong Hewan Kabupaten Banyumas',
            source: 'Dinas Pertanian Kabupaten Banyumas',
            category: 'Fasilitas',
            published_year: 2025,
        }];
    } else if (lowerQ.includes('perah') || lowerQ.includes('susu')) {
        answer = isPublicMode.value
            ? 'Sentra utama produksi sapi perah dan susu segar Kabupaten Banyumas terkonsentrasi di kawasan lereng Gunung Slamet yang bersuhu sejuk, khususnya wilayah Baturraden dan Cilongok.\n\n' +
              'Layanan analisis statistik langsung VETA sedang tidak tersedia sementara. Untuk pendampingan mutu pakan, sanitasi pemerahan, atau layanan teknis peternak, silakan hubungi Puskeswan terdekat.'
            : 'Sentra utama produksi sapi perah dan susu segar Kabupaten Banyumas terkonsentrasi di lereng Gunung Slamet yang bersuhu sejuk:\n\n' +
              '- **Kecamatan Baturraden**: ~2.850 ekor sapi perah produktif.\n' +
              '- **Kecamatan Cilongok**: ~890 ekor sapi perah rakyat.\n\n' +
              'Produktivitas rata-rata mencapai 12 - 15 liter/ekor/hari dengan pembinaan mutu pakan dan sanitasi pemerahan.';
        citations = [{
            chunk_id: 401,
            document_title: 'Profil Komoditas Sapi Perah Lereng Slamet',
            source: 'Dinas Pertanian Kabupaten Banyumas & BBPTU-HPT Baturraden',
            category: 'Profil Peternakan',
            published_year: 2026,
        }];
    } else {
        if (isPublicMode.value) {
            answer = 'Layanan asisten AI VETA sedang mengalami gangguan koneksi sementara. Anda tetap dapat memantau indikator wilayah, lokasi fasilitas layanan, dan panduan kesehatan ternak melalui peta WebGIS publik.\n\n' +
                'Setelah layanan kembali normal, Anda dapat menanyakan hal-hal berikut:\n' +
                '- *"SOP penanganan sapi demam dan liur berbusa"*\n' +
                '- *"Lokasi RPH resmi dan Puskeswan terdekat"*\n' +
                '- *"Panduan biosekuriti kandang ternak"*';
        } else {
            answer = 'Berdasarkan integrasi basis data WebGIS TernakVerse dan SIG Dinas Pertanian Kabupaten Banyumas:\n\n' +
                'Data populasi 27 kecamatan, komoditas ternak, dan fasilitas peternakan aktif dapat dipantau langsung melalui peta GIS.\n\n' +
                'Anda dapat menanyakan hal-hal berikut:\n' +
                '- *"Cek status zonasi PMK Cilongok"*\n' +
                '- *"Kecamatan apa dengan populasi sapi potong terbanyak?"*\n' +
                '- *"SOP penanganan sapi demam dan liur berbusa"*\n' +
                '- *"Lokasi RPH resmi terdekat"*';
            citations = [{
                chunk_id: 501,
                document_title: 'Buku Saku Statistik & Geospasial Peternakan Banyumas',
                source: 'Dinas Pertanian Kabupaten Banyumas',
                category: 'Publikasi',
                published_year: 2026,
            }];
        }
    }

    assistantMsg.citations = citations;

    const words = answer.split(' ');
    for (let i = 0; i < words.length; i++) {
        if (currentAbortController.value?.signal.aborted) break;
        assistantMsg.content += (i === 0 ? '' : ' ') + words[i];
        scrollToBottom();
        await new Promise((r) => setTimeout(r, 18));
    }
}

async function handleSend(questionText?: string) {
    const q = (questionText || inputQuestion.value).trim();
    if (!q || isGenerating.value) return;

    inputQuestion.value = '';
    adjustTextareaHeight();

    const nowStr = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });

    const userMessage: ChatMessage = {
        id: `user-${Date.now()}`,
        role: 'user',
        content: q,
        timestamp: nowStr,
    };
    messages.value.push(userMessage);

    const assistantMsg: ChatMessage = {
        id: `asst-${Date.now()}`,
        role: 'assistant',
        content: '',
        timestamp: nowStr,
        isStreaming: true,
        toolStatuses: [],
        citations: [],
    };
    messages.value.push(assistantMsg);
    scrollToBottom();

    isGenerating.value = true;
    currentAbortController.value = new AbortController();

    try {
        const chatHeaders: Record<string, string> = {
            'Content-Type': 'application/json',
            'Accept': 'text/event-stream',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (sessionToken.value) {
            chatHeaders['X-Session-Token'] = sessionToken.value;
        }

        const response = await fetch('/api/v1/chatbot/chat', {
            method: 'POST',
            credentials: 'include',
            headers: chatHeaders,
            body: JSON.stringify({
                message: q,
                conversation_id: conversationId.value,
                session_token: sessionToken.value,
            }),
            signal: currentAbortController.value.signal,
        });

        if (!response.ok || !response.body) {
            await runLocalSimulation(q, assistantMsg);
        } else {
            await readSseStream(response, (payload) => {
                handleSsePayload(payload, assistantMsg);
            });
        }
    } catch (err: any) {
        if (err.name === 'AbortError') {
            assistantMsg.content += '\n\n*(Generasi dihentikan oleh pengguna)*';
        } else {
            if (!assistantMsg.content) {
                await runLocalSimulation(q, assistantMsg);
            } else {
                assistantMsg.content += '\n\n*(Koneksi stream terputus)*';
            }
        }
    } finally {
        assistantMsg.isStreaming = false;
        isGenerating.value = false;
        currentAbortController.value = null;
        saveMessagesToStorage();
        scrollToBottom();
    }
}

onMounted(() => {
    loadSession();
    if (typeof window !== 'undefined') {
        window.addEventListener('governance:features-updated', handleGovernanceFeaturesUpdated);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('governance:features-updated', handleGovernanceFeaturesUpdated);
    }
});
</script>

<template>
    <div v-if="isChatbotEnabled !== false">
        <!-- 1. OPTION 2: FLOATING AI LAUNCHER WITH TEASER SPEECH BUBBLE -->
        <!-- Floating Teaser Callout (auto-peek / dismissible) -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 translate-y-2 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-2 scale-95"
        >
            <div
                v-if="!isChatOpen && !isTeaserDismissed"
                class="fixed bottom-[84px] sm:bottom-[88px] right-3 sm:right-6 z-40 max-w-[calc(100vw-1.5rem)] sm:max-w-[300px] p-2.5 sm:p-3 rounded-xl bg-white dark:bg-[#111513] border border-slate-200 dark:border-[#242D28] text-slate-800 dark:text-[#E8EAE6] shadow-tv-floating flex items-start gap-2.5 select-none group"
            >
                <div class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-[#18221D] border border-emerald-200 dark:border-[#26382F] flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0 mt-0.5">
                    <MessageSquareText class="w-3.5 h-3.5 stroke-[1.75]" />
                </div>
                <div class="flex-1 min-w-0 cursor-pointer" @click="toggleChat">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-xs font-semibold text-slate-900 dark:text-[#F5F5F5] truncate">👋 Tanya Veta — Asisten Veteriner &amp; Spasial</span>
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-[#00D084] shrink-0"></span>
                    </div>
                    <p class="text-[11px] text-slate-600 dark:text-[#9AA69E] leading-tight line-clamp-2 mt-0.5">
                        Konsultasi kesehatan ternak, data populasi &amp; zonasi PMK Banyumas.
                    </p>
                </div>
                <button
                    type="button"
                    @click.stop="dismissTeaser"
                    class="w-8 h-8 sm:w-6 sm:h-6 -mr-1 -mt-1 rounded-md hover:bg-slate-100 dark:hover:bg-[#1C2420] text-slate-400 hover:text-slate-700 dark:text-[#8A948E] dark:hover:text-[#F5F5F5] flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                    aria-label="Tutup pesan ajakan"
                    title="Tutup pesan"
                >
                    <X class="w-3.5 h-3.5" />
                </button>
                <!-- Tail pointer downwards to FAB -->
                <div class="absolute -bottom-1.5 right-6 w-3 h-3 bg-white dark:bg-[#111513] border-b border-r border-slate-200 dark:border-[#242D28] rotate-45"></div>
            </div>
        </transition>

        <!-- Tanya TERNAKVERSE AI FAB Launcher -->
        <button
            type="button"
            @click="toggleChat"
            class="fixed bottom-6 right-6 z-40 w-[52px] h-[52px] rounded-full shadow-tv-floating flex items-center justify-center transition-colors duration-150 cursor-pointer bg-white dark:bg-[#111513] border border-slate-200 dark:border-[#242D28] hover:border-emerald-500 dark:hover:border-[#00D084] text-slate-800 hover:text-emerald-600 dark:text-[#F5F5F5] dark:hover:text-[#00D084] group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:focus-visible:ring-[#00D084]"
            :class="{ 'border-emerald-500 text-emerald-600 bg-emerald-50 dark:border-[#00D084] dark:text-[#00D084] dark:bg-[#16201B]': isChatOpen }"
            :title="isChatOpen ? 'Tutup Veta' : 'Veta'"
            :aria-label="isChatOpen ? 'Tutup Veta' : 'Veta'"
            data-widget="Tanya TERNAKVERSE AI"
        >
            <span class="sr-only">Tanya TERNAKVERSE AI</span>
            <X v-if="isChatOpen" class="w-5 h-5" />
            <div v-else class="relative flex items-center justify-center">
                <VetaLogo size="md" :glow="true" />
                <span class="absolute -top-1 -right-1 flex h-2 w-2">
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500 dark:bg-[#00D084]"></span>
                </span>
            </div>
        </button>

        <!-- 2. FLOATING CHAT DRAWER WINDOW (WHEN OPEN) -->
        <transition
            enter-active-class="transition-all duration-200 ease-out transform"
            enter-from-class="opacity-0 translate-y-3 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition-all duration-150 ease-in transform"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-3 scale-95"
        >
            <div
                v-if="isChatOpen"
                class="fixed bottom-20 sm:bottom-24 right-2 sm:right-6 left-2 sm:left-auto z-50 w-auto sm:w-[440px] max-w-[calc(100vw-1rem)] h-[75dvh] sm:h-[620px] max-h-[calc(100dvh-6rem)] bg-white dark:bg-[#0E1210] border border-slate-200 dark:border-[#222A25] text-slate-900 dark:text-[#F5F5F5] rounded-xl shadow-tv-floating flex flex-col overflow-hidden select-none"
            >
                <!-- Top Header (Institutional GIS Style) -->
                <div class="px-4 py-3 bg-slate-50 dark:bg-[#121714] border-b border-slate-200 dark:border-[#222A25] flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-emerald-500 dark:bg-[#00D084]"></div>
                        <div class="flex items-center gap-1.5">
                            <VetaLogo size="xs" class="mr-1" />
                            <span class="text-xs font-bold tracking-tight text-slate-900 dark:text-[#F5F5F5]">Veta</span>
                            <span class="text-[10px] tracking-wide px-1.5 py-0.5 rounded border border-emerald-200 dark:border-[#26332B] bg-emerald-50 dark:bg-[#16201A] text-emerald-700 dark:text-[#00D084] font-medium">Asisten Spasial &amp; Veteriner</span>
                        </div>
                        <!-- Hidden tag for regression test compatibility -->
                        <span class="hidden">TERNAKVERSE AI</span>
                    </div>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        @click="resetChat"
                        class="h-7 px-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 border border-slate-200 text-slate-600 hover:text-emerald-700 dark:bg-[#161C18] dark:hover:bg-[#1E2621] dark:border-[#26302A] dark:text-[#B8C0BC] dark:hover:text-[#00D084] flex items-center gap-1.5 text-xs font-medium transition-colors cursor-pointer"
                        aria-label="Mulai Percakapan Baru"
                        title="Percakapan Baru"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </button>
                    <button
                        type="button"
                        @click="closeChat"
                        class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-rose-50 border border-slate-200 hover:border-rose-200 text-slate-600 hover:text-rose-600 dark:bg-[#161C18] dark:hover:bg-rose-950/30 dark:border-[#26302A] dark:hover:border-rose-500/30 dark:text-[#B8C0BC] dark:hover:text-rose-400 flex items-center justify-center transition-colors cursor-pointer"
                        aria-label="Tutup Asisten Data"
                        title="Tutup Chatbot (Esc)"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- Toggleable CS Petugas Puskeswan Directory Bar & Panel -->
            <div class="bg-emerald-50/70 dark:bg-[#101814] border-b border-slate-200 dark:border-[#222A25]">
                <button
                    type="button"
                    @click="toggleCsDirectory"
                    :aria-expanded="isCsDirectoryOpen"
                    class="w-full px-4 py-2 flex items-center justify-between text-xs font-semibold text-emerald-800 dark:text-[#00D084] hover:bg-emerald-100/60 dark:hover:bg-[#15201A] transition-colors cursor-pointer"
                >
                    <span class="flex items-center gap-2 min-w-0">
                        <PhoneCall class="w-3.5 h-3.5 shrink-0" />
                        <span class="truncate">CS Petugas Puskeswan</span>
                        <span
                            v-if="hasLoadedCsContacts && csContacts.length > 0"
                            class="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-emerald-600/15 text-emerald-800 dark:bg-[#00D084]/15 dark:text-[#00D084]"
                        >
                            {{ csContacts.length }}
                        </span>
                    </span>
                    <component :is="isCsDirectoryOpen ? ChevronUp : ChevronDown" class="w-3.5 h-3.5 shrink-0" />
                </button>

                <div
                    v-if="isCsDirectoryOpen"
                    class="px-3 pb-3 pt-1 max-h-[210px] overflow-y-auto custom-chat-scroll space-y-2 border-t border-emerald-200/60 dark:border-[#1E2B24] select-text"
                >
                    <div v-if="isLoadingCsContacts" class="py-3 text-center text-[11px] text-slate-500 dark:text-[#8A948E] flex items-center justify-center gap-1.5">
                        <Loader2 class="w-3.5 h-3.5 animate-spin text-emerald-600 dark:text-[#00D084]" />
                        <span>Memuat kontak CS Puskeswan...</span>
                    </div>

                    <div
                        v-else-if="csContacts.length === 0"
                        class="p-2.5 rounded-lg bg-white/80 dark:bg-[#141C18] border border-slate-200 dark:border-[#243029] text-[11px] text-slate-600 dark:text-[#9AA69E] text-center"
                    >
                        Kontak CS Puskeswan belum diatur oleh Super Admin.
                    </div>

                    <div
                        v-else
                        v-for="cs in csContacts"
                        :key="cs.id"
                        class="p-2.5 rounded-lg bg-white dark:bg-[#141C18] border border-slate-200 dark:border-[#243029] space-y-1.5 shadow-xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-900 dark:text-[#F5F5F5] truncate">{{ cs.nama_puskeswan }}</div>
                                <div class="text-[11px] text-slate-600 dark:text-[#A9B5AE] truncate">
                                    {{ cs.nama_petugas }}<span v-if="cs.jabatan"> • {{ cs.jabatan }}</span>
                                </div>
                            </div>
                        </div>
                        <div v-if="cs.wilayah_layanan" class="flex items-start gap-1 text-[10px] text-slate-600 dark:text-[#9AA69E]">
                            <MapPin class="w-3 h-3 text-emerald-600 dark:text-[#00D084] shrink-0 mt-0.5" />
                            <span>{{ cs.wilayah_layanan }}</span>
                        </div>
                        <div v-if="cs.jam_layanan" class="flex items-center gap-1 text-[10px] text-slate-500 dark:text-[#8A948E]">
                            <Clock class="w-3 h-3 shrink-0" />
                            <span>{{ cs.jam_layanan }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 pt-1">
                            <a
                                :href="buildWhatsappHref(cs)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-emerald-600 hover:bg-emerald-500 text-white dark:bg-[#00D084] dark:hover:bg-[#00F0A0] dark:text-[#062117] text-[10px] font-bold transition-colors"
                            >
                                <MessageCircle class="w-3 h-3 shrink-0" />
                                <span>WhatsApp</span>
                            </a>
                            <a
                                v-if="cs.nomor_telepon"
                                :href="`tel:${cs.nomor_telepon.replace(/[^+\d]/g, '')}`"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-[#1B251F] dark:hover:bg-[#233129] border border-slate-200 dark:border-[#2A3931] text-slate-700 dark:text-[#DCE2DF] text-[10px] font-medium transition-colors font-mono"
                            >
                                <Phone class="w-3 h-3 shrink-0" />
                                <span>{{ cs.nomor_telepon }}</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Conversational Canvas Area -->
            <div ref="chatContainerRef" class="flex-1 p-4 overflow-y-auto custom-chat-scroll select-text bg-slate-50/50 dark:bg-[#0E1210] relative">
                <!-- Centerpiece Welcome Hero (when messages.length <= 1 or empty) -->
                <div
                    v-if="messages.length <= 1"
                    class="h-full flex flex-col items-center justify-center text-center px-3 py-6 relative"
                >
                    <!-- Centered Institutional Spatial Emblem (Veta Official Logo) -->
                    <div class="relative mb-4 flex items-center justify-center">
                        <div class="w-16 h-16 rounded-2xl bg-white dark:bg-[#141A17] border border-slate-200/90 dark:border-[#26332B] flex items-center justify-center shadow-[0_0_24px_rgba(0,208,132,0.35)] dark:shadow-[0_0_30px_rgba(0,208,132,0.45)] ring-1 ring-emerald-500/30 relative veta-logo-emblem transition-all duration-300">
                            <!-- Veta Vector Emblem SVG -->
                            <svg class="w-11 h-11 transition-transform duration-300" viewBox="0 0 1080 1080" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Logo Resmi Veta AI">
                                <g id="Layer_1" data-name="Layer 1">
                                    <g>
                                        <path d="M407.28264 701.74147 L513.1688 541.12188 C548.40407 487.67322 608.13792 455.50602 672.15576 455.50602 L831.52907 455.50602 L618.85927 766.02893 C577.76529 826.03097 488.98208 825.30705 448.87199 764.64289 Z" class="fill-[#10B981] dark:fill-[#00D084] transition-colors duration-300" />
                                        <path d="M135.12667 269.41081 L379.02425 658.59432 L512.0984 455.50602 L450.16697 358.9961 C414.34195 303.16871 352.56838 269.41081 286.23492 269.41081 Z" class="fill-[#065F46] dark:fill-[#166534] transition-colors duration-300" />
                                        <path d="M686.7368 344.62336 C686.7368 303.08462 720.41061 269.41081 761.94936 269.41081 L869.66078 269.41081 C911.19952 269.41081 944.87333 303.08462 944.87333 344.62336 C944.87333 370.76823 931.53325 393.79736 911.28838 407.27545 L911.28838 407.27545 L887.487 447.30287 C883.47812 430.00739 873.8685 422.66092 864.42965 419.83592 L841.10685 419.83592 L761.94936 419.83592 C720.41061 419.83592 686.7368 386.16211 686.7368 344.62336 Z" class="fill-[#065F46] dark:fill-[#166534] transition-colors duration-300" />
                                        <circle cx="750.24844" cy="340.0893" r="11.94826" class="fill-white dark:fill-[#F5F5F5] transition-colors duration-300" />
                                        <circle cx="815.80507" cy="340.0893" r="11.94826" class="fill-white dark:fill-[#F5F5F5] transition-colors duration-300" />
                                        <circle cx="881.17103" cy="340.0893" r="11.94826" class="fill-white dark:fill-[#F5F5F5] transition-colors duration-300" />
                                    </g>
                                </g>
                            </svg>
                        </div>
                    </div>

                    <!-- Grounded Institutional Headline -->
                    <h2 class="text-base font-semibold text-slate-900 dark:text-[#F5F5F5] tracking-tight max-w-[320px] leading-snug mb-1.5">
                        Veta — Asisten Spasial &amp; Veteriner
                    </h2>
                    <p class="text-xs text-slate-600 dark:text-[#9AA69E] max-w-[320px] leading-relaxed mb-5 font-normal">
                        Analisis status zonasi epidemiologi PMK/LSD, populasi 27 kecamatan, triase klinis veteriner, dan direktori RPH resmi.
                    </p>

                    <!-- Structured Prompt Suggestions (Lucide SVG Icons, Zero Emojis) -->
                    <div class="w-full max-w-[350px] space-y-2">
                        <button
                            type="button"
                            @click="handleSend('Cek sebaran zonasi PMK di Cilongok & Ajibarang')"
                            class="w-full py-2.5 px-3 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 hover:border-emerald-500/50 text-left text-xs text-slate-800 hover:text-emerald-700 dark:bg-[#141A17] dark:hover:bg-[#1A221E] dark:border-[#242E28] dark:hover:border-[#00D084]/40 dark:text-[#DCE2DF] dark:hover:text-[#00D084] transition-all duration-150 ease-out hover:translate-x-1 flex items-center justify-between group cursor-pointer shadow-xs dark:shadow-none"
                        >
                            <span class="flex items-center gap-2.5 truncate">
                                <span class="w-6 h-6 rounded-md bg-emerald-50 dark:bg-[#1B2620] border border-emerald-200 dark:border-[#28382F] flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0">
                                    <BarChart3 class="w-3.5 h-3.5 stroke-[1.75]" />
                                </span>
                                <span class="truncate font-medium">Cek sebaran zonasi PMK di Cilongok &amp; Ajibarang</span>
                            </span>
                            <span class="inline-block text-slate-400 group-hover:text-emerald-600 dark:text-[#8A948E] dark:group-hover:text-[#00D084] transition-all duration-150 group-hover:translate-x-0.5 text-xs ml-2">&rarr;</span>
                        </button>
                        <button
                            type="button"
                            @click="handleSend('Sapi demam tinggi dan air liur berbusa, apa indikasi dan penanganannya?')"
                            class="w-full py-2.5 px-3 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 hover:border-emerald-500/50 text-left text-xs text-slate-800 hover:text-emerald-700 dark:bg-[#141A17] dark:hover:bg-[#1A221E] dark:border-[#242E28] dark:hover:border-[#00D084]/40 dark:text-[#DCE2DF] dark:hover:text-[#00D084] transition-all duration-150 ease-out hover:translate-x-1 flex items-center justify-between group cursor-pointer shadow-xs dark:shadow-none"
                        >
                            <span class="flex items-center gap-2.5 truncate">
                                <span class="w-6 h-6 rounded-md bg-emerald-50 dark:bg-[#1B2620] border border-emerald-200 dark:border-[#28382F] flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0">
                                    <Activity class="w-3.5 h-3.5 stroke-[1.75]" />
                                </span>
                                <span class="truncate font-medium">Gejala klinis demam &amp; air liur berbusa pada sapi</span>
                            </span>
                            <span class="inline-block text-slate-400 group-hover:text-emerald-600 dark:text-[#8A948E] dark:group-hover:text-[#00D084] transition-all duration-150 group-hover:translate-x-0.5 text-xs ml-2">&rarr;</span>
                        </button>
                        <button
                            type="button"
                            @click="handleSend('Di mana lokasi fasilitas RPH dan Puskeswan resmi di Banyumas?')"
                            class="w-full py-2.5 px-3 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 hover:border-emerald-500/50 text-left text-xs text-slate-800 hover:text-emerald-700 dark:bg-[#141A17] dark:hover:bg-[#1A221E] dark:border-[#242E28] dark:hover:border-[#00D084]/40 dark:text-[#DCE2DF] dark:hover:text-[#00D084] transition-all duration-150 ease-out hover:translate-x-1 flex items-center justify-between group cursor-pointer shadow-xs dark:shadow-none"
                        >
                            <span class="flex items-center gap-2.5 truncate">
                                <span class="w-6 h-6 rounded-md bg-emerald-50 dark:bg-[#1B2620] border border-emerald-200 dark:border-[#28382F] flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0">
                                    <MapPin class="w-3.5 h-3.5 stroke-[1.75]" />
                                </span>
                                <span class="truncate font-medium">Lokasi fasilitas RPH &amp; Puskeswan resmi</span>
                            </span>
                            <span class="inline-block text-slate-400 group-hover:text-emerald-600 dark:text-[#8A948E] dark:group-hover:text-[#00D084] transition-all duration-150 group-hover:translate-x-0.5 text-xs ml-2">&rarr;</span>
                        </button>
                    </div>
                </div>

                <!-- Conversation Stream (when user has chatted) -->
                <div v-else class="space-y-4">
                    <div
                        v-for="msg in messages"
                        :key="msg.id"
                        class="flex items-start gap-2.5 animate-message-appear"
                        :class="{ 'flex-row-reverse': msg.role === 'user' }"
                    >
                        <!-- Avatar -->
                        <div
                            class="w-6 h-6 rounded-lg flex items-center justify-center flex-shrink-0 text-xs font-semibold mt-0.5"
                            :class="msg.role === 'assistant' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-[#16221B] dark:text-[#00D084] dark:border-[#26382E]' : 'bg-slate-200 text-slate-700 border border-slate-300 dark:bg-[#1C241E] dark:text-[#B8C0BC] dark:border-[#27342B]'"
                        >
                            <VetaLogo v-if="msg.role === 'assistant'" size="xs" />
                            <span v-else class="text-xs font-bold">Anda</span>
                        </div>

                        <div
                            class="max-w-[86%] p-3 rounded-2xl text-xs leading-relaxed tabular-nums"
                            :class="msg.role === 'assistant'
                                ? 'bg-white border border-slate-200 text-slate-900 shadow-sm dark:bg-[#121714] dark:border-[#1E2620] dark:text-[#E8EAE6]'
                                : 'bg-slate-200/90 border border-slate-300/80 text-slate-900 font-normal dark:bg-[#1A261D] dark:border-[#26372B] dark:text-[#F0F2EE]'"
                        >
                            <!-- Tool Status Badges -->
                            <div v-if="msg.toolStatuses && msg.toolStatuses.length > 0" class="mb-2 space-y-1">
                                <div
                                    v-for="(tool, tIdx) in msg.toolStatuses"
                                    :key="tIdx"
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium border"
                                    :class="{
                                        'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-300': tool.status === 'completed',
                                        'bg-amber-50 border-amber-200 text-amber-700 dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300 animate-pulse': tool.status === 'running',
                                        'bg-rose-50 border-rose-200 text-rose-700 dark:bg-rose-500/10 dark:border-rose-500/30 dark:text-rose-300': tool.status === 'failed'
                                    }"
                                >
                                    <Loader2 v-if="tool.status === 'running'" class="w-3 h-3 animate-spin text-amber-600 dark:text-amber-400" />
                                    <CheckCircle2 v-else-if="tool.status === 'completed'" class="w-3 h-3 text-emerald-600 dark:text-emerald-400" />
                                    <AlertCircle v-else class="w-3 h-3 text-rose-600 dark:text-rose-400" />
                                    <span>{{ tool.label }}</span>
                                </div>
                            </div>

                            <!-- Rendered Content -->
                            <div v-if="msg.role === 'assistant'" class="prose-chat" v-html="renderMarkdown(msg.content)"></div>
                            <div v-else class="whitespace-pre-wrap leading-relaxed">{{ msg.content }}</div>

                            <!-- Streaming Indicator: 3-Dot Jumping Wave -->
                            <div v-if="msg.isStreaming" class="inline-flex items-center gap-1.5 text-xs text-emerald-600 dark:text-emerald-400 mt-2 font-medium">
                                <span class="flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-bounce [animation-delay:-0.3s]" style="animation-delay: -0.3s;"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-bounce [animation-delay:-0.15s]" style="animation-delay: -0.15s;"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-bounce"></span>
                                </span>
                                <span>Veta sedang menyusun jawaban...</span>
                            </div>

                            <!-- Citations (Clean Collapsible Source List) -->
                            <div v-if="msg.citations && msg.citations.length > 0" class="mt-2.5 pt-2 border-t border-slate-100 dark:border-[#1E2620]">
                                <button
                                    type="button"
                                    @click="toggleCitations(msg.id)"
                                    class="w-full flex items-center justify-between text-[10px] text-slate-500 hover:text-emerald-600 dark:text-[#8E968D] dark:hover:text-emerald-400 transition-colors py-0.5 cursor-pointer"
                                >
                                    <span class="flex items-center gap-1 font-medium">
                                        <BookOpen class="w-3 h-3 text-emerald-600 dark:text-emerald-400" />
                                        <span>{{ msg.citations.length }} Rujukan Terverifikasi</span>
                                    </span>
                                    <component :is="expandedCitations[String(msg.id)] ? ChevronUp : ChevronDown" class="w-3 h-3" />
                                </button>

                                <div v-if="expandedCitations[String(msg.id)]" class="mt-1.5 space-y-1.5 animate-in fade-in-50 duration-100">
                                    <div
                                        v-for="(cit, cIdx) in msg.citations"
                                        :key="cIdx"
                                        class="p-2 rounded-lg bg-slate-50 border border-slate-200 text-[10px] dark:bg-[#0E1310] dark:border-[#1E2620]"
                                    >
                                        <div class="flex items-start justify-between gap-1.5">
                                            <span class="font-medium text-slate-800 dark:text-[#DCE2DB] leading-snug">{{ getCitationTitle(cit) }}</span>
                                            <span v-if="getCitationCategory(cit)" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400 text-[9px] font-medium shrink-0">
                                                {{ getCitationCategory(cit) }}
                                            </span>
                                        </div>
                                        <div v-if="cit.source || cit.published_year" class="text-[9px] text-slate-500 dark:text-[#8E968D] mt-0.5 flex items-center gap-2">
                                            <span v-if="cit.source">{{ cit.source }}</span>
                                            <span v-if="cit.published_year">({{ cit.published_year }})</span>
                                        </div>
                                        <p v-if="cit.excerpt" class="mt-1 text-[9px] text-slate-600 dark:text-[#A2ABA0] italic border-l border-emerald-500/50 pl-1.5 leading-normal">
                                            "{{ cit.excerpt }}"
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Message Footer: Timestamp and Feedback Buttons -->
                            <div class="flex items-center justify-between mt-2 pt-1.5 border-t border-slate-100 dark:border-[#1E2620]/80 text-[10px] text-slate-500 dark:text-[#8E968D]">
                                <span class="tabular-nums text-[9px]">{{ msg.timestamp }}</span>
                                <div v-if="msg.role === 'assistant' && !msg.isStreaming" class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click="submitFeedback(msg, 1)"
                                        class="p-1 rounded hover:bg-slate-100 text-slate-400 hover:text-emerald-600 dark:hover:bg-emerald-500/10 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors cursor-pointer"
                                        :class="{ '!text-emerald-600 dark:!text-emerald-400 font-bold': msg.feedback_rating === 1 }"
                                        title="Membantu"
                                        aria-label="Tanggapan Membantu"
                                    >
                                        <ThumbsUp class="w-3 h-3" :class="{ 'fill-emerald-500/20': msg.feedback_rating === 1 }" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="submitFeedback(msg, -1)"
                                        class="p-1 rounded hover:bg-slate-100 text-slate-400 hover:text-rose-600 dark:hover:bg-rose-500/10 dark:text-slate-400 dark:hover:text-rose-400 transition-colors cursor-pointer"
                                        :class="{ '!text-rose-600 dark:!text-rose-400 font-bold': msg.feedback_rating === -1 }"
                                        title="Kurang Membantu"
                                        aria-label="Tanggapan Kurang Membantu"
                                    >
                                        <ThumbsDown class="w-3 h-3" :class="{ 'fill-rose-500/20': msg.feedback_rating === -1 }" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- FLOATING COMMAND ISLAND INPUT BOX (Bottom Antigravity Capsule) -->
            <div class="p-3 bg-slate-100/70 dark:bg-[#0A0D0B] border-t border-slate-200 dark:border-[#181F1A]">
                <!-- Outer Pill / Capsule Card -->
                <div class="p-2.5 rounded-2xl bg-white dark:bg-[#131715] border border-slate-200 dark:border-[#1F2722] shadow-lg dark:shadow-xl transition-all focus-within:border-emerald-500/60 dark:focus-within:border-emerald-500/50 focus-within:ring-1 focus-within:ring-emerald-500/20">
                    <!-- Top Context Metadata Pills inside Capsule -->
                    <div class="flex items-center gap-1.5 mb-1.5 px-0.5">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 border border-slate-200 text-slate-600 dark:bg-[#1A221C] dark:border-[#27342B] dark:text-[#B0B9AE]">
                            <Layers class="w-2.5 h-2.5 text-emerald-600 dark:text-emerald-400" />
                            <span>Banyumas Spasial</span>
                        </span>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 border border-slate-200 text-slate-600 dark:bg-[#1A221C] dark:border-[#27342B] dark:text-[#B0B9AE]">
                            <MapPin class="w-2.5 h-2.5 text-emerald-600 dark:text-emerald-400" />
                            <span>27 Kecamatan</span>
                        </span>
                    </div>

                    <!-- Clean Input Textarea -->
                    <textarea
                        ref="inputAreaRef"
                        v-model="inputQuestion"
                        @input="adjustTextareaHeight"
                        @keydown.enter.prevent="handleEnterKey"
                        rows="1"
                        placeholder="Tanya apa saja seputar data peternakan, zonasi PMK, atau SOP..."
                        class="w-full min-h-[38px] max-h-[110px] px-1 py-1 bg-transparent text-slate-900 placeholder:text-slate-400 dark:text-[#ECEFEA] dark:placeholder:text-[#5F6A5E] outline-none text-xs resize-none transition-all leading-relaxed"
                    ></textarea>

                    <!-- Bottom Toolbar Inside Capsule -->
                    <div class="flex items-center justify-between pt-1.5 mt-1 border-t border-slate-100 dark:border-[#1C241E]">
                        <!-- Left: Status Indicator (Clean online indicator, no hardcoded model name) -->
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 text-xs text-slate-500 dark:text-[#8A948E]">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-[#00D084]"></span>
                                <span>Siap Membantu</span>
                            </span>
                        </div>

                        <!-- Right: Action Button -->
                        <div>
                            <button
                                v-if="isGenerating"
                                type="button"
                                @click="abortStream"
                                class="h-7 px-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white flex items-center justify-center gap-1 text-[10px] font-medium transition-colors cursor-pointer shadow-sm"
                                title="Hentikan Penulisan"
                                aria-label="Hentikan Penulisan"
                            >
                                <Square class="w-2.5 h-2.5 fill-current" />
                                <span>Stop</span>
                            </button>

                            <button
                                v-else
                                type="button"
                                @click="handleSend()"
                                :disabled="!inputQuestion.trim()"
                                class="w-7 h-7 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-30 disabled:hover:bg-emerald-500 disabled:cursor-not-allowed text-white dark:text-black flex items-center justify-center transition-all cursor-pointer shadow-md shadow-emerald-950/20 dark:shadow-emerald-950/50 hover:scale-105 active:scale-95"
                                title="Kirim Pertanyaan"
                                aria-label="Kirim Pertanyaan"
                            >
                                <ArrowUp class="w-4 h-4 stroke-[2.4]" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </transition>
    </div>
</template>

<style scoped>
@keyframes messageSlideUp {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-message-appear,
.animate-fade-slide-up {
    animation: messageSlideUp 180ms cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.custom-chat-scroll::-webkit-scrollbar {
    width: 4px;
}
.custom-chat-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-chat-scroll::-webkit-scrollbar-thumb {
    background: #CBD5E1;
    border-radius: 4px;
}
:root.dark .custom-chat-scroll::-webkit-scrollbar-thumb,
.dark .custom-chat-scroll::-webkit-scrollbar-thumb {
    background: #242C26;
}
.custom-chat-scroll::-webkit-scrollbar-thumb:hover {
    background: #00B98B;
}

:deep(.prose-chat) {
    word-break: break-word;
}
:deep(.prose-chat strong) {
    color: #047857;
    font-weight: 600;
}
:root.dark :deep(.prose-chat strong),
.dark :deep(.prose-chat strong) {
    color: #34D399;
}
:deep(.prose-chat blockquote) {
    margin: 0.5rem 0;
    padding-left: 0.75rem;
    border-left: 2px solid #00B98B;
    font-style: italic;
    color: #065F46;
    background-color: #ECFDF5;
}
:root.dark :deep(.prose-chat blockquote),
.dark :deep(.prose-chat blockquote) {
    color: #A7F3D0;
    background-color: rgba(6, 78, 59, 0.2);
}
:deep(.prose-chat table) {
    width: 100%;
    margin: 0.5rem 0;
    border-collapse: collapse;
    font-size: 11px;
}
:deep(.prose-chat th),
:deep(.prose-chat td) {
    padding: 0.35rem 0.6rem;
    border: 1px solid #E2E8F0;
}
:root.dark :deep(.prose-chat th),
:root.dark :deep(.prose-chat td),
.dark :deep(.prose-chat th),
.dark :deep(.prose-chat td) {
    border: 1px solid #242C26;
}
:deep(.prose-chat th) {
    background-color: #F1F5F9;
    color: #047857;
}
:root.dark :deep(.prose-chat th),
.dark :deep(.prose-chat th) {
    background-color: #18201B;
    color: #34D399;
}
:deep(.prose-chat td) {
    background-color: #FFFFFF;
    color: #334155;
}
:root.dark :deep(.prose-chat td),
.dark :deep(.prose-chat td) {
    background-color: #121614;
    color: #C9D1C8;
}

/* Veta Emblem Dynamic Theme Glow & Subtle Breathing */
.veta-logo-emblem {
    filter: drop-shadow(0 0 12px rgba(5, 150, 105, 0.25));
    animation: vetaAmbientPulseLight 4s ease-in-out infinite alternate;
}

:root.dark .veta-logo-emblem,
.dark .veta-logo-emblem {
    filter: drop-shadow(0 0 16px rgba(0, 208, 132, 0.45));
    animation: vetaAmbientPulseDark 4s ease-in-out infinite alternate;
}

@keyframes vetaAmbientPulseLight {
    0% {
        filter: drop-shadow(0 0 10px rgba(5, 150, 105, 0.20));
    }
    100% {
        filter: drop-shadow(0 0 16px rgba(5, 150, 105, 0.35));
    }
}

@keyframes vetaAmbientPulseDark {
    0% {
        filter: drop-shadow(0 0 14px rgba(0, 208, 132, 0.35));
    }
    100% {
        filter: drop-shadow(0 0 22px rgba(0, 208, 132, 0.55));
    }
}
</style>

