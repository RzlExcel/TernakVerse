<?php

declare(strict_types=1);

namespace App\Services\Chatbot;

use App\Models\KnowledgeChunk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Service to execute semantic vector similarity searches over the knowledge base
 * with PostgreSQL pgvector HNSW acceleration and adaptive fallback for SQLite/tests.
 */
class VectorSearchService
{
    /**
     * Create a new VectorSearchService instance.
     */
    public function __construct(
        protected EmbeddingService $embeddingService
    ) {}

    /**
     * Search relevant knowledge chunks using vector cosine distance and adaptive fallback.
     *
     * @param  string  $query  User query text to search
     * @param  int  $limit  Maximum number of results to retrieve
     * @param  array<string, mixed>  $filters  Metadata filter criteria (e.g. kategori_penyakit, sumber, spesies_terkait)
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 5, array $filters = []): Collection
    {
        if (! $this->hasTableReady()) {
            Log::info('VectorSearchService: knowledge_chunks table does not exist.');

            return collect();
        }

        $safeFilters = $this->sanitizeFilters($filters);
        $queryEmbedding = $this->embeddingService->generateEmbedding($query);

        if ($this->isPgVectorAvailable()) {
            try {
                return $this->searchWithPgVector($queryEmbedding, $limit, $safeFilters);
            } catch (\Throwable $e) {
                Log::warning('VectorSearchService: pgvector search failed, falling back to adaptive search', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->searchAdaptive($query, $queryEmbedding, $limit, $safeFilters);
    }

    /**
     * Filter metadata criteria keys against a strict alphanumeric/underscore allowlist.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function sanitizeFilters(array $filters): array
    {
        $sanitized = [];
        foreach ($filters as $key => $value) {
            if (! $this->isValidMetadataFilterKey($key)) {
                continue;
            }
            if ($value !== null && $value !== '') {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Validate metadata JSON path key against strict identifier pattern.
     */
    protected function isValidMetadataFilterKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-zA-Z0-9_]{1,40}$/', $key) === 1;
    }

    /**
     * Check if the knowledge_chunks table is ready.
     * Caches true result for 300 seconds to prevent repeated schema checks.
     */
    protected function hasTableReady(): bool
    {
        $cacheKey = 'chatbot:schema:knowledge_chunks_ready';
        if (Cache::get($cacheKey) === true) {
            return true;
        }

        try {
            $ready = Schema::hasTable('knowledge_chunks');
            if ($ready) {
                Cache::put($cacheKey, true, 300);
            }

            return $ready;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Check if PostgreSQL pgvector extension and vector column are active.
     * Caches true result for 300 seconds to avoid repeating pg_extension queries.
     */
    protected function isPgVectorAvailable(): bool
    {
        $cacheKey = 'chatbot:pgvector_available';
        if (Cache::get($cacheKey) === true) {
            return true;
        }

        try {
            if (DB::connection()->getDriverName() !== 'pgsql') {
                return false;
            }

            if (! $this->hasTableReady() || ! Schema::hasColumn('knowledge_chunks', 'embedding')) {
                return false;
            }

            $extension = DB::select('SELECT 1 FROM pg_extension WHERE extname = ? LIMIT 1', ['vector']);
            $available = ! empty($extension);
            if ($available) {
                Cache::put($cacheKey, true, 300);
            }

            return $available;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Perform pgvector cosine distance search using the <=> operator.
     *
     * @param  array<int, float>  $queryEmbedding
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    protected function searchWithPgVector(array $queryEmbedding, int $limit, array $filters): Collection
    {
        $vectorLiteral = '['.implode(',', $queryEmbedding).']';

        if (class_exists(KnowledgeChunk::class)) {
            $queryBuilder = KnowledgeChunk::query();
            if (method_exists(KnowledgeChunk::class, 'document')) {
                $queryBuilder->with('document');
            }

            foreach ($filters as $key => $value) {
                if ($this->isValidMetadataFilterKey($key) && $value !== null && $value !== '') {
                    $queryBuilder->where("metadata->{$key}", $value);
                }
            }

            // Cosine similarity score = 1 - (embedding <=> target_vector)
            $queryBuilder->selectRaw('knowledge_chunks.*, (1 - (embedding <=> ?::vector)) as search_score', [$vectorLiteral])
                ->orderByRaw('embedding <=> ?::vector ASC', [$vectorLiteral])
                ->limit($limit);

            $records = $queryBuilder->get();

            return $this->formatResults($records);
        }

        // Direct database query fallback
        $queryBuilder = DB::table('knowledge_chunks');
        if (Schema::hasTable('knowledge_documents')) {
            $queryBuilder->leftJoin('knowledge_documents', 'knowledge_chunks.document_id', '=', 'knowledge_documents.id')
                ->select(
                    'knowledge_chunks.*',
                    'knowledge_documents.title as doc_title',
                    'knowledge_documents.author as doc_author',
                    'knowledge_documents.published_year as doc_published_year'
                );
        } else {
            $queryBuilder->select('knowledge_chunks.*');
        }

        foreach ($filters as $key => $value) {
            if ($this->isValidMetadataFilterKey($key) && $value !== null && $value !== '') {
                $queryBuilder->where("knowledge_chunks.metadata->{$key}", $value);
            }
        }

        $queryBuilder->selectRaw('(1 - (knowledge_chunks.embedding <=> ?::vector)) as search_score', [$vectorLiteral])
            ->orderByRaw('knowledge_chunks.embedding <=> ?::vector ASC', [$vectorLiteral])
            ->limit($limit);

        $records = $queryBuilder->get();

        return $this->formatResults($records);
    }

    /**
     * Perform adaptive search using PHP cosine similarity calculation or keyword overlap.
     *
     * @param  array<int, float>  $queryEmbedding
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    protected function searchAdaptive(string $query, array $queryEmbedding, int $limit, array $filters): Collection
    {
        $columns = [
            'knowledge_chunks.id',
            'knowledge_chunks.document_id',
            'knowledge_chunks.chunk_index',
            'knowledge_chunks.content',
            'knowledge_chunks.metadata',
            'knowledge_chunks.embedding',
        ];

        if (class_exists(KnowledgeChunk::class)) {
            $queryBuilder = KnowledgeChunk::query()->select($columns);
            if (method_exists(KnowledgeChunk::class, 'document')) {
                $queryBuilder->with('document');
            }
        } else {
            $queryBuilder = DB::table('knowledge_chunks');
            if (Schema::hasTable('knowledge_documents')) {
                $queryBuilder->leftJoin('knowledge_documents', 'knowledge_chunks.document_id', '=', 'knowledge_documents.id')
                    ->select(
                        array_merge($columns, [
                            'knowledge_documents.title as doc_title',
                            'knowledge_documents.author as doc_author',
                            'knowledge_documents.published_year as doc_published_year',
                        ])
                    );
            } else {
                $queryBuilder->select($columns);
            }
        }

        try {
            foreach ($filters as $key => $value) {
                if ($this->isValidMetadataFilterKey($key) && $value !== null && $value !== '') {
                    $queryBuilder->where("metadata->{$key}", $value);
                }
            }
        } catch (\Throwable) {
            // Driver may not support json path query; will filter in PHP below
        }

        $candidateLimit = max(100, $limit * 25);
        $chunks = $queryBuilder->limit($candidateLimit)->get();
        $scoredChunks = [];

        foreach ($chunks as $chunk) {
            $metadata = $this->extractMetadata($chunk);

            if (! $this->matchesFilters($metadata, $filters)) {
                continue;
            }

            $chunkEmbedding = $this->extractEmbedding($chunk);

            if (! empty($chunkEmbedding)) {
                $score = $this->embeddingService->cosineSimilarity($queryEmbedding, $chunkEmbedding);
            } else {
                $score = $this->calculateKeywordScore($query, (string) ($chunk->content ?? ''), $metadata);
            }

            $chunk->search_score = $score;
            $scoredChunks[] = $chunk;
        }

        usort($scoredChunks, function ($a, $b) {
            $scoreA = (float) ($a->search_score ?? 0.0);
            $scoreB = (float) ($b->search_score ?? 0.0);
            if ($scoreA !== $scoreB) {
                return $scoreB <=> $scoreA;
            }

            return ((int) ($a->chunk_index ?? 0)) <=> ((int) ($b->chunk_index ?? 0));
        });

        $topChunks = array_slice($scoredChunks, 0, $limit);

        return $this->formatResults(collect($topChunks));
    }

    /**
     * Extract metadata array from chunk model or DB record.
     *
     * @return array<string, mixed>
     */
    protected function extractMetadata(mixed $chunk): array
    {
        $metadata = $chunk->metadata ?? [];
        if (is_array($metadata)) {
            return $metadata;
        }

        if (is_string($metadata)) {
            $decoded = json_decode($metadata, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Extract embedding float array from chunk model or DB record.
     *
     * @return array<int, float>|null
     */
    protected function extractEmbedding(mixed $chunk): ?array
    {
        $embedding = $chunk->embedding ?? null;
        if (is_array($embedding) && ! empty($embedding)) {
            return array_map(fn ($v) => (float) $v, $embedding);
        }

        if (is_string($embedding)) {
            $trimmed = trim($embedding);
            if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    return array_map(fn ($v) => (float) $v, $decoded);
                }

                $inner = trim($trimmed, '[]');
                $parts = explode(',', $inner);

                return array_map(fn ($v) => (float) trim($v), $parts);
            }
        }

        return null;
    }

    /**
     * Check if chunk metadata matches all given filter criteria.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $filters
     */
    protected function matchesFilters(array $metadata, array $filters): bool
    {
        foreach ($filters as $key => $expectedValue) {
            if ($expectedValue === null || $expectedValue === '') {
                continue;
            }

            $actualValue = $metadata[$key] ?? null;
            if ($actualValue === null) {
                return false;
            }

            if (is_scalar($actualValue) && is_scalar($expectedValue)) {
                if (strcasecmp((string) $actualValue, (string) $expectedValue) !== 0) {
                    return false;
                }
            } elseif ($actualValue != $expectedValue) {
                return false;
            }
        }

        return true;
    }

    /**
     * Compute fallback keyword overlap score between query and chunk content.
     *
     * @param  array<string, mixed>  $metadata
     */
    protected function calculateKeywordScore(string $query, string $content, array $metadata): float
    {
        $tokens = array_filter(
            explode(' ', mb_strtolower((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $query))),
            fn (string $token) => mb_strlen($token) > 2
        );

        if (empty($tokens)) {
            return 0.1;
        }

        $corpus = mb_strtolower($content);
        foreach ($metadata as $metaValue) {
            if (is_scalar($metaValue)) {
                $corpus .= ' '.mb_strtolower((string) $metaValue);
            }
        }

        $matched = 0;
        foreach ($tokens as $token) {
            if (str_contains($corpus, $token)) {
                $matched++;
            }
        }

        return round($matched / count($tokens), 4);
    }

    /**
     * Format retrieved chunk records into standardized response collection.
     *
     * @param  iterable<mixed>  $chunks
     * @return Collection<int, array<string, mixed>>
     */
    protected function formatResults(iterable $chunks): Collection
    {
        $collection = $chunks instanceof Collection ? $chunks : collect($chunks);

        return $collection->map(function ($chunk) {
            $metadata = $this->extractMetadata($chunk);

            $document = null;
            if (isset($chunk->document)) {
                $document = $chunk->document;
            } elseif (isset($chunk->document_id) && Schema::hasTable('knowledge_documents')) {
                $document = DB::table('knowledge_documents')->where('id', $chunk->document_id)->first();
            }

            $docTitle = $document?->title ?? ($chunk->doc_title ?? ($metadata['judul_dokumen'] ?? null));
            $docAuthor = $document?->author ?? ($chunk->doc_author ?? ($metadata['sumber'] ?? null));
            $docYear = $document?->published_year ?? ($chunk->doc_published_year ?? ($metadata['tahun'] ?? null));
            $category = $metadata['kategori_penyakit'] ?? null;

            $rawScore = $chunk->search_score ?? ($chunk->score ?? 0.0);
            $score = round((float) $rawScore, 4);

            return [
                'id' => $chunk->id,
                'chunk_index' => (int) ($chunk->chunk_index ?? 0),
                'content' => (string) ($chunk->content ?? ''),
                'metadata' => $metadata,
                'score' => $score,
                'citation' => [
                    'chunk_id' => $chunk->id,
                    'document_title' => $docTitle,
                    'source' => $docAuthor,
                    'published_year' => $docYear ? (int) $docYear : null,
                    'category' => $category,
                ],
            ];
        });
    }
}
