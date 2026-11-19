<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Missing FK, filter, and composite indexes to add in up() and drop in down().
     *
     * @var list<array{table: string, columns: list<string>, name: string}>
     */
    private const INDEXES_TO_ADD = [
        [
            'table' => 'chatbot_messages',
            'columns' => ['conversation_id'],
            'name' => 'idx_chatbot_messages_conversation',
        ],
        [
            'table' => 'knowledge_chunks',
            'columns' => ['document_id'],
            'name' => 'idx_knowledge_chunks_document',
        ],
        [
            'table' => 'chatbot_conversations',
            'columns' => ['user_id'],
            'name' => 'idx_chatbot_conversations_user',
        ],
        [
            'table' => 'kasus_penyakit',
            'columns' => ['desa_id', 'tahun', 'triwulan'],
            'name' => 'idx_kasus_desa_periode',
        ],
        [
            'table' => 'audit_logs',
            'columns' => ['table_name', 'created_at'],
            'name' => 'idx_audit_table_created',
        ],
        [
            'table' => 'audit_logs',
            'columns' => ['action', 'created_at'],
            'name' => 'idx_audit_action_created',
        ],
        [
            'table' => 'audit_logs',
            'columns' => ['record_id'],
            'name' => 'idx_audit_record_id',
        ],
        [
            'table' => 'fasilitas_rph',
            'columns' => ['status_operasional'],
            'name' => 'idx_fasilitas_status',
        ],
        [
            'table' => 'ip_access_rules',
            'columns' => ['is_active', 'rule_type'],
            'name' => 'idx_ip_rules_active_type',
        ],
        [
            'table' => 'zona_snapshot_kecamatan',
            'columns' => ['kecamatan_id', 'waktu_kalkulasi'],
            'name' => 'idx_zona_kecamatan_waktu',
        ],
        [
            'table' => 'zona_snapshot_kecamatan',
            'columns' => ['tahun', 'triwulan'],
            'name' => 'idx_zona_kecamatan_periode',
        ],
    ];

    /**
     * Duplicate or left-prefix redundant indexes to drop in up() and restore in down().
     *
     * @var list<array{table: string, columns: list<string>, name: string}>
     */
    private const REDUNDANT_INDEXES = [
        [
            'table' => 'kecamatan',
            'columns' => ['kode_kecamatan'],
            'name' => 'idx_kecamatan_kode',
        ],
        [
            'table' => 'zona_snapshot_kecamatan',
            'columns' => ['kecamatan_id', 'penyakit_id', 'tahun', 'triwulan'],
            'name' => 'idx_zona_kecamatan_lookup',
        ],
        [
            'table' => 'zona_snapshot_desa',
            'columns' => ['desa_id', 'penyakit_id', 'tahun', 'triwulan'],
            'name' => 'idx_zona_desa_lookup',
        ],
        [
            'table' => 'populasi_ternak',
            'columns' => ['tahun', 'triwulan'],
            'name' => 'idx_populasi_periode',
        ],
        [
            'table' => 'produksi_ternak',
            'columns' => ['tahun', 'triwulan'],
            'name' => 'idx_produksi_periode',
        ],
        [
            'table' => 'kasus_penyakit',
            'columns' => ['tahun', 'triwulan'],
            'name' => 'idx_kasus_periode',
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->ensureIndexes(self::INDEXES_TO_ADD);
        $this->dropIndexes(self::REDUNDANT_INDEXES);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropIndexes(self::INDEXES_TO_ADD);
        $this->ensureIndexes(self::REDUNDANT_INDEXES);
    }

    /**
     * Create each missing index when its target table and columns exist.
     *
     * @param  list<array{table: string, columns: list<string>, name: string}>  $indexes
     */
    private function ensureIndexes(array $indexes): void
    {
        foreach ($indexes as $definition) {
            $tableName = $definition['table'];
            $columns = $definition['columns'];
            $indexName = $definition['name'];

            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (! Schema::hasColumns($tableName, $columns)) {
                continue;
            }

            if (Schema::hasIndex($tableName, $indexName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                $table->index($columns, $indexName);
            });
        }
    }

    /**
     * Drop each target index when its table and index exist.
     *
     * @param  list<array{table: string, columns: list<string>, name: string}>  $indexes
     */
    private function dropIndexes(array $indexes): void
    {
        foreach ($indexes as $definition) {
            $tableName = $definition['table'];
            $indexName = $definition['name'];

            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (! Schema::hasIndex($tableName, $indexName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->dropIndex($indexName);
            });
        }
    }
};
