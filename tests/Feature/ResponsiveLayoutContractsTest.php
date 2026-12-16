<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

final class ResponsiveLayoutContractsTest extends TestCase
{
    public function test_leaflet_webgis_map_enforces_responsive_sizing_and_overlay_contracts(): void
    {
        $content = $this->readResource('js/components/ternakverse/LeafletWebGisMap.vue');

        $forbidden = [
            'min-h-[580px]',
            'lg:min-h-[720px]',
        ];

        $required = [
            'min-h-0',
            'top-[64px] left-3',
            'sm:right-[88px]',
            'w-11 h-11 sm:w-auto sm:h-10',
            'bottom-[184px] right-3 sm:bottom-[180px] sm:right-4',
            "showBasemapMenu ? 'z-50' : 'z-20'",
            'currentBasemap',
            'searchQuery',
            'scaleValues',
            'formattedCoordinates',
            'recenter',
        ];

        foreach ($forbidden as $snippet) {
            $this->assertStringNotContainsString(
                $snippet,
                $content,
                "LeafletWebGisMap.vue must not contain forbidden fixed min-height class '{$snippet}' (R-01)."
            );
        }

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "LeafletWebGisMap.vue must contain required contract '{$snippet}'."
            );
        }
    }

    public function test_public_portal_enforces_dvh_viewport_shell_and_mobile_filter_trigger(): void
    {
        $content = $this->readResource('js/Pages/Public/Portal.vue');

        $this->assertStringNotContainsString(
            'h-[calc(100vh-56px)]',
            $content,
            'Public/Portal.vue must not use legacy h-[calc(100vh-56px)] (R-01).'
        );

        $required = [
            'h-screen',
            'w-screen',
            'overflow-hidden',
            'portal-viewport-shell',
            '@supports (height: 100dvh)',
            'bottom-3 left-[64px] sm:bottom-[68px] sm:left-4',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "Public/Portal.vue must contain required contract '{$snippet}' (R-01, R-02)."
            );
        }
    }

    public function test_dinas_portal_enforces_dvh_viewport_shell_mobile_trigger_and_kpi_touch_targets(): void
    {
        $content = $this->readResource('js/Pages/Internal/DinasPortal.vue');

        $required = [
            'dinas-viewport-shell',
            '@supports (height: 100dvh)',
            'bottom-3 left-[64px] sm:bottom-[68px] sm:left-4',
            'min-h-[44px] h-11',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "Internal/DinasPortal.vue must contain required contract '{$snippet}' (R-01, R-02, R-12)."
            );
        }
    }

    public function test_admin_portal_enforces_dvh_viewport_shell_webgis_flex_layout_and_line_budget(): void
    {
        $path = $this->resourcePath('js/Pages/Internal/AdminPortal.vue');
        $content = $this->readResource('js/Pages/Internal/AdminPortal.vue');

        $lines = file($path);
        $this->assertIsArray($lines, 'AdminPortal.vue must be readable as lines.');
        $lineCount = count($lines);

        $this->assertLessThan(
            500,
            $lineCount,
            "Internal/AdminPortal.vue must remain modularized under 500 lines (actual: {$lineCount})."
        );

        $required = [
            'admin-viewport-shell',
            '@supports (height: 100dvh)',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "Internal/AdminPortal.vue must contain required contract '{$snippet}' (R-01, R-10)."
            );
        }

        $this->assertStringNotContainsString(
            'AdminWebGisTab',
            $content,
            'Internal/AdminPortal.vue must not mount removed AdminWebGisTab (UI-01).'
        );

        $this->assertStringNotContainsString(
            "currentTab === 'webgis'",
            $content,
            "Internal/AdminPortal.vue must not branch on removed 'webgis' tab (UI-01)."
        );
    }

    public function test_admin_webgis_tab_enforces_responsive_toolbar_drawer_and_touch_targets(): void
    {
        $content = $this->readResource('js/components/ternakverse/admin/webgis/AdminWebGisTab.vue');

        $this->assertStringNotContainsString(
            'h-[calc(100%-48px)]',
            $content,
            'AdminWebGisTab.vue must not use legacy h-[calc(100%-48px)] (R-01, R-10).'
        );

        $required = [
            'md:flex-nowrap',
            'hidden xl:flex',
            'xl:hidden',
            'bottom-3 left-[64px] sm:bottom-[68px] sm:left-4',
            'w-11 h-11 sm:w-9 sm:h-9',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "AdminWebGisTab.vue must contain required contract '{$snippet}' (R-01, R-02, R-10)."
            );
        }
    }

    public function test_selected_region_panel_enforces_responsive_positioning_and_height_bounds(): void
    {
        $content = $this->readResource('js/components/ternakverse/SelectedRegionPanel.vue');

        $required = [
            'top-[104px] left-3 right-[64px] sm:top-[64px] sm:left-auto sm:right-[68px]',
            'max-h-[calc(100%-296px)] sm:max-h-[calc(100%-252px)]',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "SelectedRegionPanel.vue must contain required contract '{$snippet}' (R-06)."
            );
        }
    }

    public function test_region_detail_analytics_modal_enforces_responsive_grid_and_dvh_max_height(): void
    {
        $content = $this->readResource('js/components/ternakverse/RegionDetailAnalyticsModal.vue');

        $this->assertStringNotContainsString(
            'max-h-[90vh]',
            $content,
            'RegionDetailAnalyticsModal.vue must not contain legacy max-h-[90vh] (R-09).'
        );

        $required = [
            'grid-cols-1 sm:grid-cols-3',
            'max-h-[90dvh]',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "RegionDetailAnalyticsModal.vue must contain required contract '{$snippet}' (R-09)."
            );
        }
    }

    public function test_chatbot_drawer_enforces_mobile_dvh_bounds_and_preserves_fab_contracts(): void
    {
        $content = $this->readResource('js/components/ternakverse/ChatbotDrawer.vue');

        $forbidden = [
            'h-[75vh]',
            'max-h-[calc(100vh-6rem)]',
        ];

        $required = [
            'bottom-6 right-6',
            'rounded-full',
            'Tanya TERNAKVERSE AI',
            'MessageSquareText',
            'bottom-[84px] sm:bottom-[88px]',
            'line-clamp-2',
            'h-[75dvh]',
            'max-h-[calc(100dvh-6rem)]',
        ];

        foreach ($forbidden as $snippet) {
            $this->assertStringNotContainsString(
                $snippet,
                $content,
                "ChatbotDrawer.vue must not contain legacy vh height '{$snippet}' (R-04)."
            );
        }

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "ChatbotDrawer.vue must contain required contract '{$snippet}' (R-04)."
            );
        }
    }

    public function test_notification_popover_enforces_mobile_fixed_positioning_and_dvh_max_height(): void
    {
        $content = $this->readResource('js/components/ternakverse/admin/NotificationPopover.vue');

        $this->assertStringNotContainsString(
            'max-h-[calc(100vh-5rem)]',
            $content,
            'NotificationPopover.vue must not contain legacy max-h-[calc(100vh-5rem)] (R-07).'
        );

        $required = [
            'fixed left-3 right-3 top-14',
            'max-h-[calc(100dvh-5rem)]',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "NotificationPopover.vue must contain required contract '{$snippet}' (R-07)."
            );
        }
    }

    public function test_dinas_dashboard_enforces_mobile_navigation_wrapping_and_raw_inspector_default(): void
    {
        $content = $this->readResource('js/Pages/Dinas/Dashboard.vue');

        $required = [
            'md:hidden',
            'portalUrls.dinas',
            'portalUrls.admin',
            '/internal/dinas',
            '/internal/admin',
            'flex flex-wrap',
            'grid-cols-2 sm:grid-cols-4',
            'showRaw = ref(false)',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "Dinas/Dashboard.vue must contain required contract '{$snippet}' (R-08)."
            );
        }

        $this->assertMatchesRegularExpression(
            '/<nav[^>]*md:hidden[^>]*>.*?:href="portalUrls\.dinas".*?:href="portalUrls\.admin".*?<\/nav>/s',
            $content,
            'Dinas/Dashboard.vue md:hidden mobile nav must bind :href to portalUrls.dinas and portalUrls.admin (R-08).'
        );

        $this->assertMatchesRegularExpression(
            '/const portalUrls = computed\(\(\) => \{.*?\/internal\/dinas.*?\/internal\/admin.*?\}\)/s',
            $content,
            'Dinas/Dashboard.vue portalUrls computed must define fallback defaults to /internal/dinas and /internal/admin.'
        );

        $this->assertMatchesRegularExpression(
            '/<!-- Triwulan Selector -->\s*<div[^>]*flex flex-wrap/',
            $content,
            'Dinas/Dashboard.vue Triwulan selector container must use flex flex-wrap (R-08).'
        );
    }

    public function test_admin_data_tab_enforces_wrapping_filters_and_responsive_pagination(): void
    {
        $content = $this->readResource('js/components/ternakverse/admin/AdminDataTab.vue');

        $this->assertStringNotContainsString(
            'sm:flex-nowrap',
            $content,
            'AdminDataTab.vue must not contain sm:flex-nowrap on filter controls (R-11).'
        );

        $required = [
            'w-full sm:w-48',
            'w-full sm:w-44',
            'flex-wrap',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "AdminDataTab.vue must contain required contract '{$snippet}' (R-11)."
            );
        }

        $this->assertMatchesRegularExpression(
            '/<!-- FOOTER TABEL -->.*?flex flex-wrap.*?<!-- Pagination Controls -->\s*<div[^>]*flex flex-wrap/s',
            $content,
            'AdminDataTab.vue pagination footer and controls must use flex-wrap (R-11).'
        );
    }

    public function test_admin_rbac_tab_enforces_sticky_save_bar_mobile_toast_and_wrapping_headers(): void
    {
        $content = $this->readResource('js/components/ternakverse/admin/rbac/AdminRbacTab.vue');

        $required = [
            'sticky bottom-4',
            'fixed top-4 left-3 right-3 sm:left-auto sm:top-5 sm:right-5',
            'flex flex-wrap items-start justify-between gap-3 pb-3 border-b',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "AdminRbacTab.vue must contain required contract '{$snippet}' (R-11)."
            );
        }
    }

    public function test_theme_toggle_and_uat_form_enforce_touch_friendly_controls_without_fixed_overlap(): void
    {
        $uatFormContent = $this->readResource('js/Pages/Public/UatForm.vue');
        $themeToggleContent = $this->readResource('js/components/ternakverse/ThemeToggle.vue');

        $this->assertStringNotContainsString(
            'fixed top-4 right-4 z-50',
            $uatFormContent,
            'Public/UatForm.vue must not position ThemeToggle with fixed top-4 right-4 z-50 (R-03).'
        );

        $uatRequired = [
            'touch-friendly',
            'h-11 sm:h-9',
            'Langkah {{ currentStep }} dari 5',
        ];

        foreach ($uatRequired as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $uatFormContent,
                "Public/UatForm.vue must contain required contract '{$snippet}' (R-03, R-12)."
            );
        }

        $themeToggleRequired = [
            'touchFriendly',
            'w-11 h-11',
        ];

        foreach ($themeToggleRequired as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $themeToggleContent,
                "ThemeToggle.vue must contain required contract '{$snippet}' (R-03, R-12)."
            );
        }
    }

    public function test_internal_login_enforces_touch_friendly_password_toggle_and_preserves_contracts(): void
    {
        $content = $this->readResource('js/Pages/Internal/Login.vue');

        $required = [
            'h-11 w-11 sm:h-10 sm:w-10',
            'showPassword',
            'Eye',
            'EyeOff',
            "showPassword ? 'text' : 'password'",
            'Sembunyikan kata sandi',
            'Tampilkan kata sandi',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $content,
                "Internal/Login.vue must contain required contract '{$snippet}' (R-12)."
            );
        }
    }

    public function test_webgis_heatmap_is_locked_to_populasi_category_and_disabled_otherwise(): void
    {
        $mapContent = $this->readResource('js/components/ternakverse/LeafletWebGisMap.vue');
        $sidebarContent = $this->readResource('js/components/ternakverse/MapSidebar.vue');

        $this->assertStringContainsString(
            "isEnabled && props.selectedMetric.kategori === 'Populasi'",
            $mapContent,
            'LeafletWebGisMap.vue must lock heatmap rendering to Populasi category only (BUG-01).'
        );

        $sidebarRequired = [
            "layerId === 'heatmapPopulasi' && props.activeKategori !== 'Populasi'",
            'Khusus kategori Populasi',
            ':disabled="isLayerDisabled(layer.id)"',
        ];

        foreach ($sidebarRequired as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $sidebarContent,
                "MapSidebar.vue must contain heatmap category lock contract '{$snippet}' (BUG-01)."
            );
        }
    }

    public function test_selected_region_badge_uses_max_content_width_and_svg_pin(): void
    {
        $mapContent = $this->readResource('js/components/ternakverse/LeafletWebGisMap.vue');

        $required = [
            'function syncSelectedBadge()',
            'width: max-content;',
            '<svg class="tv-selected-pin"',
            'tv-selected-badge',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $mapContent,
                "LeafletWebGisMap.vue must contain selected region badge contract '{$snippet}' (UI-02)."
            );
        }
    }

    public function test_map_sidebar_disease_legend_renders_dynamic_data_year(): void
    {
        $sidebarContent = $this->readResource('js/components/ternakverse/MapSidebar.vue');

        $required = [
            'const diseaseDataYear = computed(',
            'Status Zona Wilayah (Tahun {{ diseaseDataYear }}):',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $sidebarContent,
                "MapSidebar.vue must contain dynamic disease year legend contract '{$snippet}' (UI-03)."
            );
        }
    }

    public function test_admin_command_palette_and_category_filter_contracts(): void
    {
        $topBarContent = $this->readResource('js/components/ternakverse/admin/AdminTopBar.vue');
        $composableContent = $this->readResource('js/composables/ternakverse/admin/useAdminPortal.ts');

        $topBarRequired = [
            'role="listbox"',
            'id="admin-command-palette-listbox"',
            "(e: 'selectCategory', category: string): void",
            "emit('selectCategory', item.filterKey)",
        ];

        foreach ($topBarRequired as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $topBarContent,
                "AdminTopBar.vue must contain Command Palette contract '{$snippet}' (REV-02)."
            );
        }

        $composableRequired = [
            "selectedCategoryFilter.value === 'kambing_perah'",
            "selectedCategoryFilter.value === 'domba'",
            "selectedCategoryFilter.value === 'ayam_petelur'",
        ];

        foreach ($composableRequired as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $composableContent,
                "useAdminPortal.ts must handle category filter '{$snippet}' (REV-02)."
            );
        }
    }

    public function test_admin_laporan_tab_routes_multi_sheet_excel_to_server_endpoint(): void
    {
        $laporanContent = $this->readResource('js/components/ternakverse/admin/AdminLaporanTab.vue');

        $required = [
            'function downloadMultiSheetExcel()',
            '/internal/laporan/ekspor-excel?',
            'buildExportPeriodQuery(tahun)',
        ];

        foreach ($required as $snippet) {
            $this->assertStringContainsString(
                $snippet,
                $laporanContent,
                "AdminLaporanTab.vue must route multi-sheet Excel export to server endpoint '{$snippet}' (BUG-04)."
            );
        }
    }

    private function resourcePath(string $relativePath): string
    {
        return dirname(__DIR__, 2).'/resources/'.ltrim($relativePath, '/');
    }

    private function readResource(string $relativePath): string
    {
        $path = $this->resourcePath($relativePath);

        $this->assertFileExists($path, "Expected Vue resource file to exist at {$path}.");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Expected Vue resource file to be readable at {$path}.");

        return $content;
    }
}
