<?php
namespace WPUmbrella\Services;

class Snapshot
{
    public function getData()
    {
        $plugins = wp_umbrella_get_service('PluginsProvider')->getPlugins();
        $wordpressData = wp_umbrella_get_service('WordPressProvider')->get();
        $themes = wp_umbrella_get_service('ThemesProvider')->getThemes();
        $databaseOptimization = wp_umbrella_get_service('DatabaseOptimizationManager')->getData();

        return [
            'plugins' => $plugins,
            'warnings' => $wordpressData,
            'themes' => $themes,
            'database_optimization' => $databaseOptimization,
            'unlisted_code' => $this->getUnlistedCode(),
            'emptied_files' => $this->getEmptiedFiles(),
            'tls_probe' => $this->getTlsProbe(),
            'translations' => wp_umbrella_get_service('LanguagesProvider')->getData(),
            'network' => $this->getNetwork(),
            'loopback_stats' => $this->getLoopbackStats(),
            'client_ip_shadow' => $this->getClientIpShadow(),
            'auth_shadow' => $this->getAuthShadow(),
            'licenses' => $this->getLicenses(),
            'restore_router' => $this->getRestoreRouter(),
        ];
    }

    /**
     * @return array|null Null on a network subsite or when the report fails.
     */
    protected function getRestoreRouter()
    {
        try {
            return wp_umbrella_get_service('RootRouter')->report();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array|null Null when the detection fails.
     */
    protected function getLicenses()
    {
        try {
            return wp_umbrella_get_service('LicenseManager')->getAllLicenses([
                'only_active' => true,
                'include_not_found' => false,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getAuthShadow()
    {
        try {
            return wp_umbrella_get_service('AuthShadow')->getData();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getClientIpShadow()
    {
        try {
            return wp_umbrella_get_service('ClientIpShadow')->getData();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getLoopbackStats()
    {
        try {
            return wp_umbrella_get_service('LoopbackStats')->getData();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array Empty on a single site install.
     */
    protected function getNetwork()
    {
        try {
            return wp_umbrella_get_service('NetworkIdentity')->getData();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function getTlsProbe()
    {
        try {
            $probe = wp_umbrella_get_service('CertificateProbe');

            if (!$probe) {
                return null;
            }

            return $probe->getState();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getUnlistedCode()
    {
        try {
            return wp_umbrella_get_service('UnlistedCodeAnalyzer')->analyze();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getEmptiedFiles()
    {
        try {
            return wp_umbrella_get_service('EmptiedFileAnalyzer')->analyze();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function handle()
    {
        $data = $this->getData();

        wp_umbrella_get_service('Projects')->snapshotData($data);
    }
}
