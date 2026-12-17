<?php
namespace WPUmbrella\Services\Security;

use WPUmbrella\Actions\Hardening\SecurityHeaders;

if (!defined('ABSPATH')) {
    exit;
}

class HtaccessFile
{
    const MARKER = 'WP Umbrella';
    const HEADERS_MARKER = 'WP Umbrella Headers';
    const BLOCK_VERSION = 12;
    const UPLOADS_BLOCK_VERSION = 2;
    const SANDBOX_DIRNAME = 'wpu-htcheck';
    const CANARY_DIRNAME = 'wpu-canary';
    const UPLOADS_PROBE_TRANSIENT = 'wp_umbrella_uploads_php_probe';
    const CANARY_OUTPUT = 'wpu-canary-ok';
    const CANARY_SOURCE = "<?php echo 'wpu' . '-canary-' . 'ok';";

    /**
     * Every rule of the block is relative to the WordPress directory, and Apache
     * resolves a RewriteRule pattern against the directory holding the file, so
     * ABSPATH is the only place the block does what it claims. get_home_path()
     * would answer the document root, which on a "WordPress in its own
     * directory" install is neither the same directory nor reliably resolvable:
     * it derives the path from SCRIPT_FILENAME, and a request routed by the root
     * index.php makes it fall back to "/".
     */
    public function getPath()
    {
        return rtrim(ABSPATH, '/\\') . '/.htaccess';
    }

    /**
     * Apache inherits Header directives into subdirectories but not RewriteRule
     * patterns, so the two halves of the block belong in two different files on
     * a "WordPress in its own directory" install: the rules in ABSPATH, where
     * they match, and the headers at the document root, which is the only
     * .htaccess Apache reads for a front page served by the root index.php.
     */
    public function getHeadersPath()
    {
        return $this->getHomePath() . '/.htaccess';
    }

    public function usesSeparateHeadersFile()
    {
        return $this->getHeadersPath() !== $this->getPath();
    }

    /**
     * Derived from ABSPATH rather than get_home_path(), which resolves through
     * SCRIPT_FILENAME and answers "/" on the very layout this exists for.
     */
    protected function getHomePath()
    {
        $abspath = rtrim(ABSPATH, '/\\');
        $home = $this->normalizeUrl(get_option('home'));
        $siteurl = $this->normalizeUrl(get_option('siteurl'));

        if ($home === '' || $siteurl === '' || strcasecmp($home, $siteurl) === 0) {
            return $abspath;
        }

        if (stripos($siteurl, $home . '/') !== 0) {
            return $abspath;
        }

        $suffix = '/' . trim(substr($siteurl, strlen($home)), '/');

        return substr($abspath, -strlen($suffix)) === $suffix
            ? substr($abspath, 0, -strlen($suffix))
            : $abspath;
    }

    protected function normalizeUrl($url)
    {
        if (!is_string($url)) {
            return '';
        }

        return rtrim(preg_replace('#^https?://#i', '', $url), '/');
    }

    public function exists()
    {
        return file_exists($this->getPath());
    }

    public function getUploadsPath()
    {
        $upload = wp_upload_dir(null, false);

        if (!is_array($upload) || empty($upload['basedir']) || !empty($upload['error'])) {
            return null;
        }

        return rtrim($upload['basedir'], '/\\') . '/.htaccess';
    }

    public function hasUploadsBlock()
    {
        $path = $this->getUploadsPath();

        if ($path === null || !file_exists($path) || !is_readable($path)) {
            return false;
        }

        $contents = file_get_contents($path);

        return is_string($contents) && strpos($contents, '# BEGIN ' . self::MARKER) !== false;
    }

    public function hasCurrentUploadsBlock()
    {
        if (!$this->hasUploadsBlock()) {
            return false;
        }

        $contents = file_get_contents($this->getUploadsPath());

        return is_string($contents)
            && preg_match('/# BEGIN ' . self::MARKER . '.*?^# Version: ' . self::UPLOADS_BLOCK_VERSION . '$.*?# END ' . self::MARKER . '/ms', $contents) === 1;
    }

    public function isWritable()
    {
        $path = $this->getPath();

        return file_exists($path) && is_writable($path);
    }

    public function getContents()
    {
        $path = $this->getPath();

        if (!file_exists($path) || !is_readable($path)) {
            return '';
        }

        $contents = file_get_contents($path);

        return is_string($contents) ? $contents : '';
    }

    public function hasUmbrellaBlock()
    {
        $contents = $this->getContents();

        return $contents !== '' && strpos($contents, '# BEGIN ' . self::MARKER) !== false;
    }

    /**
     * The security headers ride along with the block because a full page cache
     * answers before the plugins load, and a header added by PHP never reaches
     * a visitor who is served a cached page. When the document root is a
     * different directory they move to their own block over there instead.
     */
    public function getUmbrellaBlockLines()
    {
        $lines = $this->getHardeningLines();

        if (!$this->usesSeparateHeadersFile() && $this->securityHeadersEnabled()) {
            $lines = array_merge($lines, $this->getSecurityHeaderLines());
        }

        return $lines;
    }

    protected function securityHeadersEnabled()
    {
        return wp_umbrella_get_service('HardeningSettings')->isEnabled('security_headers');
    }

    /**
     * Same values as the PHP filter, read from the same constant so the two
     * paths cannot drift. Apache keeps the headers PHP sends and the ones
     * "Header always" sets in two separate tables and sends both, so the
     * single-valued headers are unset from the first before they are set in
     * the second. Content-Security-Policy is not: unsetting it would also drop
     * a policy another plugin sends, and two copies of ours are harmless.
     * X-Powered-By is only removed.
     */
    protected function getSecurityHeaderLines()
    {
        $replaced = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        $lines = ['<IfModule mod_headers.c>'];

        foreach ($replaced as $name => $value) {
            $lines[] = 'Header unset ' . $name;
            $lines[] = 'Header always set ' . $name . ' "' . $value . '"';
        }

        $lines[] = 'Header always set Content-Security-Policy "' . SecurityHeaders::CONTENT_SECURITY_POLICY . '"';
        $lines[] = 'Header unset X-Powered-By';
        $lines[] = '</IfModule>';

        return $lines;
    }

    /**
     * The header set as v11 wrote it, before X-Powered-By was removed.
     */
    protected function getV11SecurityHeaderLines()
    {
        return [
            '<IfModule mod_headers.c>',
            'Header unset X-Frame-Options',
            'Header always set X-Frame-Options "SAMEORIGIN"',
            'Header unset X-Content-Type-Options',
            'Header always set X-Content-Type-Options "nosniff"',
            'Header unset Referrer-Policy',
            'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
            'Header always set Content-Security-Policy "' . SecurityHeaders::CONTENT_SECURITY_POLICY . '"',
            '</IfModule>',
        ];
    }

    /**
     * The header set as v6 to v10 wrote it, before each header was unset first.
     */
    protected function getV10SecurityHeaderLines()
    {
        return [
            '<IfModule mod_headers.c>',
            'Header always set X-Frame-Options "SAMEORIGIN"',
            'Header always set X-Content-Type-Options "nosniff"',
            'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
            'Header always set Content-Security-Policy "' . SecurityHeaders::CONTENT_SECURITY_POLICY . '"',
            '</IfModule>',
        ];
    }

    /**
     * The header set as v5 wrote it, before Content-Security-Policy joined it.
     */
    protected function getPreviousSecurityHeaderLines()
    {
        return [
            '<IfModule mod_headers.c>',
            'Header always set X-Frame-Options "SAMEORIGIN"',
            'Header always set X-Content-Type-Options "nosniff"',
            'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
            '</IfModule>',
        ];
    }

    /**
     * The extensions a shared host may hand to a PHP handler, read from here
     * by the root block and by the uploads block so the two cannot drift.
     */
    protected function getScriptExtensions()
    {
        return 'php[0-9]?|pht|phtm|phtml|phps|phar|sh';
    }

    protected function getNoScriptDirectories()
    {
        return [
            'uploads',
            'upgrade',
            'languages',
            'fonts',
            'gravatars',
            'wp-rocket-config',
        ];
    }

    /**
     * Matched in full, by the <FilesMatch> guard on a basename and by the
     * rewrite guard on the last segment of a path.
     */
    protected function getProtectedNames()
    {
        return 'wp-config\.php|\.env|\.user\.ini|debug\.log|error_log|readme\.html|license\.txt'
            . '|composer\.json|composer\.lock|package\.json|package-lock\.json|npm-shrinkwrap\.json'
            . '|yarn\.lock|pnpm-lock\.yaml|Gemfile\.lock'
            . '|\.nfs[0-9a-f]{8,}|\.maintenance';
    }

    /**
     * Three shapes in one pattern, matched case-insensitively by the caller,
     * against a whole path as well as against a basename.
     *
     * Dumps stand anywhere in the name, words are anchored on its end, and an
     * appended suffix counts only behind a source or configuration extension.
     */
    protected function getSensitiveSuffixes()
    {
        $dumps = 'sql\.gz|sql';
        $words = 'old|save|copy|tmp|disabled|bak|bkp|orig|swp';
        $sources = 'php[0-9]?|pht|phtm|phtml|phps|phar|inc|env';
        $appended = 'old|bak|save|orig|bkp|copy|tmp|swp|disabled|txt|1';

        return '(\.(' . $dumps . ')(\.|$)'
            . '|\.(' . $words . ')$'
            . '|\.(' . $sources . ')[-._]?(' . $appended . ')(\.|$)'
            . '|~$)';
    }

    protected function getHardeningLines()
    {
        return $this->buildHardeningLines(!is_multisite());
    }

    /**
     * Two Apache mechanics shape every pattern below.
     *
     * A RewriteRule pattern is matched against the URL path, and PATH_INFO is
     * part of that path, so an extension test ends on (/|$) rather than on the
     * end of the string: the last segment of a request is not necessarily the
     * file Apache resolves it to. A <FilesMatch> section is the other way
     * around, it is handed the resolved basename and never sees PATH_INFO.
     *
     * And mod_mime maps an extension onto a handler without regard for case,
     * so every pattern reading an extension carries [NC] or (?i).
     *
     * The multisite state is a parameter rather than a call because the
     * accepted-variant list needs both shapes of the block.
     */
    protected function buildHardeningLines($withWpIncludesRule)
    {
        $extensions = '(' . $this->getScriptExtensions() . ')';
        $names = $this->getProtectedNames();
        $suffixes = $this->getSensitiveSuffixes();

        $lines = [
            '# Version: ' . self::BLOCK_VERSION,
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
        ];

        foreach ($this->getNoScriptDirectories() as $directory) {
            $lines[] = 'RewriteRule ^wp-content/' . $directory . '/.*\.' . $extensions . '(\.|/|$) - [NC,F,L]';
        }

        if ($withWpIncludesRule) {
            $lines[] = 'RewriteRule ^wp-includes/[^/]+\.php(/|$) - [NC,F,L]';
        }

        $lines[] = 'RewriteRule ^wp-includes/js/tinymce/langs/.+\.php - [NC,F,L]';
        $lines[] = 'RewriteRule ^wp-includes/theme-compat/ - [NC,F,L]';
        $lines[] = 'RewriteRule (^|/)\.(git|svn|hg)(/|$) - [NC,F,L]';
        $lines[] = 'RewriteRule ^wp-content/(plugins|themes)/[^/]+/(readme|changelog)\.(txt|md)(/|$) - [NC,F,L]';

        // mod_rewrite is a per-directory module and RewriteRule is rejected
        // inside a <Files> or <FilesMatch> section, so the rewrite form of the
        // two guards below is written here, at the level of the file, against
        // the same two patterns.
        $lines[] = 'RewriteCond %{REQUEST_FILENAME} -f';
        $lines[] = 'RewriteCond %{REQUEST_URI} (^|/)(' . $names . ')(/|$) [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';

        $lines[] = 'RewriteCond %{REQUEST_FILENAME} -f';
        $lines[] = 'RewriteCond %{REQUEST_URI} ' . $suffixes . ' [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';
        $lines[] = '</IfModule>';

        // No "Options -Indexes" here: a host that does not grant the Options
        // override answers 500 on it.
        $denied = $this->getFileDenyLines();

        $lines[] = '<FilesMatch "(?i)^(' . $names . ')$">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        $lines[] = '<FilesMatch "(?i)' . $suffixes . '">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        return $lines;
    }

    /**
     * The blocks as v8 to v11 wrote them, frozen so they cannot drift with the
     * current one.
     */
    protected function buildV8HardeningLines($withWpIncludesRule)
    {
        return $this->buildFrozenHardeningLines($withWpIncludesRule, 8, $this->getV8ProtectedNames());
    }

    protected function buildV9HardeningLines($withWpIncludesRule)
    {
        return $this->buildFrozenHardeningLines($withWpIncludesRule, 9, $this->getV8ProtectedNames() . '|\.nfs[0-9a-f]{8,}');
    }

    protected function buildV10HardeningLines($withWpIncludesRule)
    {
        return $this->buildFrozenHardeningLines($withWpIncludesRule, 10, $this->getV8ProtectedNames() . '|\.nfs[0-9a-f]{8,}|\.maintenance');
    }

    protected function buildV11HardeningLines($withWpIncludesRule)
    {
        return $this->buildFrozenHardeningLines(
            $withWpIncludesRule,
            11,
            $this->getV8ProtectedNames() . '|\.nfs[0-9a-f]{8,}|\.maintenance',
            '(\.|/|$)'
        );
    }

    protected function getV8ProtectedNames()
    {
        return 'wp-config\.php|\.env|\.user\.ini|debug\.log|error_log|readme\.html|license\.txt'
            . '|composer\.json|composer\.lock|package\.json|package-lock\.json|npm-shrinkwrap\.json'
            . '|yarn\.lock|pnpm-lock\.yaml|Gemfile\.lock';
    }

    protected function buildFrozenHardeningLines($withWpIncludesRule, $version, $names, $scriptEnd = '(/|$)')
    {
        $extensions = '(php[0-9]?|pht|phtm|phtml|phps|phar|sh)';
        $suffixes = '(\.(sql\.gz|sql)(\.|$)'
            . '|\.(old|save|copy|tmp|disabled|bak|bkp|orig|swp)$'
            . '|\.(php[0-9]?|pht|phtm|phtml|phps|phar|inc|env)[-._]?'
            . '(old|bak|save|orig|bkp|copy|tmp|swp|disabled|txt|1)(\.|$)'
            . '|~$)';

        $lines = [
            '# Version: ' . $version,
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
        ];

        foreach (['uploads', 'upgrade', 'languages', 'fonts', 'gravatars', 'wp-rocket-config'] as $directory) {
            $lines[] = 'RewriteRule ^wp-content/' . $directory . '/.*\.' . $extensions . $scriptEnd . ' - [NC,F,L]';
        }

        if ($withWpIncludesRule) {
            $lines[] = 'RewriteRule ^wp-includes/[^/]+\.php(/|$) - [NC,F,L]';
        }

        $lines[] = 'RewriteRule ^wp-includes/js/tinymce/langs/.+\.php - [NC,F,L]';
        $lines[] = 'RewriteRule ^wp-includes/theme-compat/ - [NC,F,L]';
        $lines[] = 'RewriteRule (^|/)\.(git|svn|hg)(/|$) - [NC,F,L]';

        $lines[] = 'RewriteCond %{REQUEST_FILENAME} -f';
        $lines[] = 'RewriteCond %{REQUEST_URI} (^|/)(' . $names . ')(/|$) [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';

        $lines[] = 'RewriteCond %{REQUEST_FILENAME} -f';
        $lines[] = 'RewriteCond %{REQUEST_URI} ' . $suffixes . ' [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';
        $lines[] = '</IfModule>';

        $denied = $this->getFileDenyLines();

        $lines[] = '<FilesMatch "(?i)^(' . $names . ')$">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        $lines[] = '<FilesMatch "(?i)' . $suffixes . '">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        return $lines;
    }

    /**
     * The block as v6 wrote it, frozen so it cannot drift with the current one.
     */
    protected function buildLegacyHardeningLines($withWpIncludesRule)
    {
        $extensions = '(php[0-9]?|phtml|sh)';

        $lines = [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
            'RewriteRule ^wp-content/uploads/.*\.' . $extensions . '$ - [F,L]',
            'RewriteRule ^wp-content/upgrade/.*\.' . $extensions . '$ - [F,L]',
        ];

        if ($withWpIncludesRule) {
            $lines[] = 'RewriteRule ^wp-includes/[^/]+\.php$ - [F,L]';
        }

        $lines[] = 'RewriteRule ^wp-includes/js/tinymce/langs/.+\.php - [F,L]';
        $lines[] = 'RewriteRule ^wp-includes/theme-compat/ - [F,L]';
        $lines[] = 'RewriteRule (^|/)\.(git|svn|hg)(/|$) - [F,L]';
        $lines[] = '</IfModule>';

        $denied = $this->getFileDenyLines();

        $lines[] = '<FilesMatch "^(wp-config\.php|\.env|\.user\.ini|debug\.log|error_log|readme\.html|license\.txt|composer\.json|composer\.lock|package\.json)$">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        $lines[] = '<FilesMatch "(\.(sql|sql\.gz|bak|old|swp)|~)$">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        return $lines;
    }

    /**
     * The block as v7 wrote it, frozen so it cannot drift with the current one.
     */
    protected function buildPreviousHardeningLines($withWpIncludesRule)
    {
        $extensions = '(php[0-9]?|pht|phtm|phtml|phps|phar|sh)';
        $names = 'wp-config\.php|\.env|\.user\.ini|debug\.log|error_log|readme\.html|license\.txt'
            . '|composer\.json|composer\.lock|package\.json|package-lock\.json|npm-shrinkwrap\.json'
            . '|yarn\.lock|pnpm-lock\.yaml|Gemfile\.lock';
        $suffixes = '(\.(sql\.gz|sql)(\.|$)'
            . '|\.(old|save|copy|tmp|disabled|bak|bkp|orig|swp)$'
            . '|\.(php[0-9]?|pht|phtm|phtml|phps|phar|inc|env)[-._]?'
            . '(old|bak|save|orig|bkp|copy|tmp|swp|disabled|txt|1)(\.|$)'
            . '|~$)';

        $lines = [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
        ];

        foreach (['uploads', 'upgrade', 'languages', 'fonts', 'gravatars', 'wp-rocket-config'] as $directory) {
            $lines[] = 'RewriteRule ^wp-content/' . $directory . '/.*\.' . $extensions . '(/|$) - [NC,F,L]';
        }

        if ($withWpIncludesRule) {
            $lines[] = 'RewriteRule ^wp-includes/[^/]+\.php(/|$) - [NC,F,L]';
        }

        $lines[] = 'RewriteRule ^wp-includes/js/tinymce/langs/.+\.php - [NC,F,L]';
        $lines[] = 'RewriteRule ^wp-includes/theme-compat/ - [NC,F,L]';
        $lines[] = 'RewriteRule (^|/)\.(git|svn|hg)(/|$) - [NC,F,L]';
        $lines[] = 'RewriteCond %{REQUEST_URI} (^|/)(' . $names . ')(/|$) [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';
        $lines[] = 'RewriteCond %{REQUEST_FILENAME} -f';
        $lines[] = 'RewriteCond %{REQUEST_URI} ' . $suffixes . ' [NC]';
        $lines[] = 'RewriteRule .* - [F,L]';
        $lines[] = '</IfModule>';

        $denied = $this->getFileDenyLines();

        $lines[] = '<FilesMatch "(?i)^(' . $names . ')$">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        $lines[] = '<FilesMatch "(?i)' . $suffixes . '">';
        $lines = array_merge($lines, $denied);
        $lines[] = '</FilesMatch>';

        return $lines;
    }

    /**
     * For a whole directory, where a RewriteRule is in a context that accepts
     * it. Every arm says the same thing to a different module.
     */
    public function getDenyLines()
    {
        return array_merge($this->getFileDenyLines(), [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
            'RewriteRule .* - [F,L]',
            '</IfModule>',
        ]);
    }

    /**
     * For the inside of a <FilesMatch> section, which takes neither
     * RewriteEngine nor RewriteRule.
     */
    protected function getFileDenyLines()
    {
        return [
            '<IfModule mod_authz_core.c>',
            'Require all denied',
            '</IfModule>',
            '<IfModule !mod_authz_core.c>',
            'Order allow,deny',
            'Deny from all',
            '</IfModule>',
        ];
    }

    public function getUploadsBlockLines()
    {
        $lines = ['# Version: ' . self::UPLOADS_BLOCK_VERSION];

        $lines[] = '<FilesMatch "(?i)\.(' . $this->getScriptExtensions() . ')(\.|$)">';
        $lines = array_merge($lines, $this->getFileDenyLines());
        $lines[] = '</FilesMatch>';

        $lines[] = '<FilesMatch "(?i)^\.nfs[0-9a-f]{8,}$">';
        $lines = array_merge($lines, $this->getFileDenyLines());
        $lines[] = '</FilesMatch>';

        return $lines;
    }

    public function getLegacyBlockLines()
    {
        return [
            '<IfModule mod_rewrite.c>',
            'RewriteRule ^wp-content/uploads/.*\.php$ - [F,L]',
            '</IfModule>',
        ];
    }

    public function getBlockVersion()
    {
        $inner = $this->getUmbrellaBlockInner();

        if ($inner === null) {
            return null;
        }

        if (preg_match('/^#\s*Version:\s*(\d+)/mi', $inner, $matches)) {
            return (int) $matches[1];
        }

        return 1;
    }

    public function isUmbrellaBlockCanonical()
    {
        $inner = $this->getUmbrellaBlockInner();

        if ($inner === null) {
            return false;
        }

        if ($this->getBlockVersion() === 1) {
            return $this->matchesLines($inner, $this->getLegacyBlockLines());
        }

        $inner = $this->withoutRetiredIndexesOption($inner);

        foreach ($this->getAcceptedBlockVariants() as $variant) {
            if ($this->matchesLines($inner, $variant)) {
                return true;
            }
        }

        return false;
    }

    protected function getAcceptedBlockVariants()
    {
        $rulesets = [
            $this->buildHardeningLines(true),
            $this->buildHardeningLines(false),
            $this->buildV11HardeningLines(true),
            $this->buildV11HardeningLines(false),
            $this->buildV10HardeningLines(true),
            $this->buildV10HardeningLines(false),
            $this->buildV9HardeningLines(true),
            $this->buildV9HardeningLines(false),
            $this->buildV8HardeningLines(true),
            $this->buildV8HardeningLines(false),
            $this->buildPreviousHardeningLines(true),
            $this->buildPreviousHardeningLines(false),
            $this->buildLegacyHardeningLines(true),
            $this->buildLegacyHardeningLines(false),
        ];

        $headerSets = [
            [],
            $this->getSecurityHeaderLines(),
            $this->getV11SecurityHeaderLines(),
            $this->getV10SecurityHeaderLines(),
            $this->getPreviousSecurityHeaderLines(),
        ];

        $variants = [];

        foreach ($rulesets as $rules) {
            foreach ($headerSets as $headers) {
                $variants[] = array_merge($rules, $headers);
            }
        }

        return $variants;
    }

    protected function withoutRetiredIndexesOption($inner)
    {
        return preg_replace('/^[ \t]*Options\s+-Indexes[ \t]*(\r\n|\r|\n)?/mi', '', $inner);
    }

    protected function matchesLines($inner, array $canonical)
    {
        return $this->normalizeLines($inner) === $this->normalizeLines(implode("\n", $canonical));
    }

    protected function getUmbrellaBlockInner()
    {
        $contents = $this->getContents();

        if (preg_match('/# BEGIN ' . self::MARKER . '(.*?)# END ' . self::MARKER . '/s', $contents, $matches)) {
            return $matches[1];
        }

        return null;
    }

    protected function normalizeLines($content)
    {
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $result = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }

            $result[] = $line;
        }

        return implode("\n", $result);
    }

    public function writeUmbrellaBlock()
    {
        $result = $this->doWriteUmbrellaBlock();

        wp_umbrella_get_service('HardeningSettings')->recordBlockState($result);

        return $result;
    }

    protected function doWriteUmbrellaBlock()
    {
        if (empty($_SERVER['SERVER_SOFTWARE'])) {
            return ['status' => 'not_applicable', 'reason' => 'no_server_context'];
        }

        if (wp_umbrella_get_service('WebServer')->isNginx()) {
            return ['status' => 'not_applicable', 'reason' => 'nginx'];
        }

        $path = $this->getPath();

        if (!$this->isRootWritable()) {
            return $this->writeUploadsBlockAlone();
        }

        $lines = $this->getUmbrellaBlockLines();

        $sandbox = $this->sandboxCheck($lines);

        if ($sandbox !== 'ok') {
            return ['status' => 'error', 'reason' => $sandbox];
        }

        // The check after the write reads the home page. If the site already
        // refuses that request (challenge page, maintenance), the check could
        // never pass, and its failure would blame the rules.
        $homeBefore = $this->probeCode(home_url('/'));

        if ($homeBefore === null || $homeBefore >= 400) {
            return ['status' => 'error', 'reason' => 'home_blocked'];
        }

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $snapshot = file_exists($path) ? file_get_contents($path) : null;

        $written = insert_with_markers($path, self::MARKER, $lines) && $this->moveBlockAboveWordPress($path);

        if (!$written) {
            $this->restore($path, $snapshot);

            return ['status' => 'error', 'reason' => 'write_failed'];
        }

        $uploadsBlockExisted = $this->hasUploadsBlock();
        $uploads = $this->writeUploadsBlock(false);

        $headersPath = $this->getHeadersPath();
        $headersSnapshot = file_exists($headersPath) ? file_get_contents($headersPath) : null;
        $headers = $this->securityHeadersEnabled()
            ? $this->writeSecurityHeadersBlock()
            : $this->cleanSecurityHeadersBlock();

        try {
            $selfCheck = $this->selfCheck();
        } catch (\Throwable $error) {
            $selfCheck = ['safe' => false, 'reason' => 'self_check_error'];
        }

        if (!$selfCheck['safe']) {
            $this->restore($path, $snapshot);

            if ($this->usesSeparateHeadersFile()) {
                $this->restore($headersPath, $headersSnapshot);
            }

            if (!$uploadsBlockExisted && isset($uploads['status']) && $uploads['status'] === 'ok') {
                $this->cleanUploadsBlock();
            }

            return ['status' => 'error', 'reason' => $selfCheck['reason']];
        }

        return [
            'status' => 'ok',
            'uploads' => $uploads,
            'headers' => $headers,
            'self_check' => $selfCheck['reason'],
        ];
    }

    /**
     * The multisite WordPress block ends rewrite processing for every existing
     * file with "RewriteRule ^ - [L]", and a server that reads only rewrite
     * rules from .htaccess has nothing else to apply, so the block has to come
     * first. insert_with_markers() keeps a block where it is and appends a new
     * one, which lands it under WordPress.
     */
    public function isBlockBelowWordPress()
    {
        $positions = $this->getMarkerPositions(preg_split('/\r\n|\r|\n/', $this->getContents()));

        return $positions !== null && $positions['begin'] > $positions['wordpress'];
    }

    protected function moveBlockAboveWordPress($path)
    {
        $handle = fopen($path, 'r+');

        if (!$handle) {
            return false;
        }

        flock($handle, LOCK_EX);

        $contents = stream_get_contents($handle);
        $moved = is_string($contents) ? $this->withBlockAboveWordPress($contents) : false;

        if (is_string($moved) && $moved !== $contents) {
            ftruncate($handle, 0);
            rewind($handle);
            $moved = fwrite($handle, $moved) === strlen($moved) && fflush($handle);
        }

        flock($handle, LOCK_UN);
        fclose($handle);

        return $moved !== false;
    }

    protected function withBlockAboveWordPress($contents)
    {
        $eol = strpos($contents, "\r\n") !== false ? "\r\n" : "\n";
        $lines = preg_split('/\r\n|\r|\n/', $contents);
        $positions = $this->getMarkerPositions($lines);

        if ($positions === null || $positions['begin'] < $positions['wordpress']) {
            return $contents;
        }

        $block = array_splice($lines, $positions['begin'], $positions['end'] - $positions['begin'] + 1);
        array_splice($lines, $positions['wordpress'], 0, $block);

        return implode($eol, $lines);
    }

    /**
     * @return array{wordpress: int, begin: int, end: int}|null
     */
    protected function getMarkerPositions(array $lines)
    {
        $trimmed = array_map('trim', $lines);
        $wordpress = array_search('# BEGIN WordPress', $trimmed, true);
        $begin = array_search('# BEGIN ' . self::MARKER, $trimmed, true);
        $end = array_search('# END ' . self::MARKER, $trimmed, true);

        if ($wordpress === false || $begin === false || $end === false || $end < $begin) {
            return null;
        }

        return ['wordpress' => $wordpress, 'begin' => $begin, 'end' => $end];
    }

    protected function isRootWritable()
    {
        $path = $this->getPath();

        return file_exists($path) ? is_writable($path) : is_writable(dirname($path));
    }

    public function isUploadsOnlyState()
    {
        return !$this->hasUmbrellaBlock()
            && $this->hasUploadsBlock()
            && !$this->isRootWritable();
    }

    protected function writeUploadsBlockAlone()
    {
        // A block already at the current version is left alone.
        if ($this->hasCurrentUploadsBlock()) {
            return ['status' => 'partial', 'reason' => 'root_not_writable'];
        }

        $uploads = $this->writeUploadsBlock();

        if (!isset($uploads['status']) || $uploads['status'] !== 'ok') {
            return ['status' => 'error', 'reason' => 'not_writable', 'uploads' => $uploads];
        }

        return ['status' => 'partial', 'reason' => 'root_not_writable', 'uploads' => $uploads];
    }

    public function writeUploadsBlock($verifyDirectives = true)
    {
        if (empty($_SERVER['SERVER_SOFTWARE'])) {
            return ['status' => 'not_applicable', 'reason' => 'no_server_context'];
        }

        if (wp_umbrella_get_service('WebServer')->isNginx()) {
            return ['status' => 'not_applicable', 'reason' => 'nginx'];
        }

        $path = $this->getUploadsPath();

        if ($path === null) {
            return ['status' => 'error', 'reason' => 'no_uploads_dir'];
        }

        if (file_exists($path)) {
            if (!is_writable($path)) {
                return ['status' => 'error', 'reason' => 'not_writable'];
            }
        } elseif (!is_dir(dirname($path)) || !is_writable(dirname($path))) {
            return ['status' => 'error', 'reason' => 'not_writable'];
        }

        $lines = $this->getUploadsBlockLines();

        if ($verifyDirectives) {
            $sandbox = $this->sandboxCheck($lines);

            if ($sandbox !== 'ok') {
                return ['status' => 'error', 'reason' => $sandbox];
            }
        }

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $written = insert_with_markers($path, self::MARKER, $lines);

        return $written ? ['status' => 'ok'] : ['status' => 'error', 'reason' => 'write_failed'];
    }

    public function hasSecurityHeadersBlock()
    {
        $path = $this->getHeadersPath();

        if (!file_exists($path) || !is_readable($path)) {
            return false;
        }

        $contents = file_get_contents($path);

        return is_string($contents) && strpos($contents, '# BEGIN ' . self::HEADERS_MARKER) !== false;
    }

    public function writeSecurityHeadersBlock()
    {
        if (!$this->usesSeparateHeadersFile()) {
            return ['status' => 'not_applicable', 'reason' => 'same_file'];
        }

        $path = $this->getHeadersPath();

        if (file_exists($path)) {
            if (!is_writable($path)) {
                return ['status' => 'error', 'reason' => 'not_writable'];
            }
        } elseif (!is_writable(dirname($path))) {
            return ['status' => 'error', 'reason' => 'not_writable'];
        }

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $written = insert_with_markers($path, self::HEADERS_MARKER, $this->getSecurityHeaderLines());

        return $written ? ['status' => 'ok'] : ['status' => 'error', 'reason' => 'write_failed'];
    }

    public function cleanSecurityHeadersBlock()
    {
        if (!$this->usesSeparateHeadersFile()) {
            return ['status' => 'noop', 'reason' => 'same_file'];
        }

        $path = $this->getHeadersPath();

        if (!file_exists($path) || !$this->hasSecurityHeadersBlock()) {
            return ['status' => 'noop', 'reason' => 'no_block'];
        }

        if (!is_writable($path)) {
            return ['status' => 'error', 'reason' => 'not_writable'];
        }

        $stripped = $this->stripBlock(file_get_contents($path), self::HEADERS_MARKER);
        $written = file_put_contents($path, $stripped);

        return $written !== false ? ['status' => 'ok'] : ['status' => 'error', 'reason' => 'write_failed'];
    }

    public function cleanUploadsBlock()
    {
        $path = $this->getUploadsPath();

        if ($path === null || !file_exists($path)) {
            return ['status' => 'noop', 'reason' => 'no_file'];
        }

        if (!is_writable($path)) {
            return ['status' => 'error', 'reason' => 'not_writable'];
        }

        $contents = file_get_contents($path);

        if (!is_string($contents) || strpos($contents, '# BEGIN ' . self::MARKER) === false) {
            return ['status' => 'noop', 'reason' => 'no_block'];
        }

        $written = file_put_contents($path, $this->stripBlock($contents));

        return $written !== false ? ['status' => 'ok'] : ['status' => 'error', 'reason' => 'write_failed'];
    }

    protected function sandboxCheck($lines)
    {
        $upload = wp_upload_dir();

        if (!is_array($upload) || empty($upload['basedir']) || empty($upload['baseurl']) || !empty($upload['error'])) {
            return 'verification_unavailable';
        }

        $dir = rtrim($upload['basedir'], '/\\') . '/' . self::SANDBOX_DIRNAME;
        $baseUrl = rtrim($upload['baseurl'], '/\\') . '/' . self::SANDBOX_DIRNAME;

        if (!wp_mkdir_p($dir)) {
            return 'verification_unavailable';
        }

        $canaryPath = $dir . '/canary.txt';
        $htaccessPath = $dir . '/.htaccess';

        if (file_exists($htaccessPath)) {
            wp_delete_file($htaccessPath);
        }

        try {
            if (file_put_contents($canaryPath, 'wp-umbrella-htcheck') === false) {
                return 'verification_unavailable';
            }

            if ($this->probeCode($baseUrl . '/canary.txt') !== 200) {
                return 'verification_unavailable';
            }

            if (file_put_contents($htaccessPath, implode("\n", $lines) . "\n") === false) {
                return 'verification_unavailable';
            }

            $code = $this->probeCode($baseUrl . '/canary.txt');

            if ($code === 200) {
                return 'ok';
            }

            if ($code !== null && $code >= 500) {
                return 'unsafe_directives';
            }

            return 'verification_unavailable';
        } finally {
            wp_delete_file($htaccessPath);
            wp_delete_file($canaryPath);
            @rmdir($dir);
        }
    }

    /**
     * @return array{safe: bool, reason: string}
     */
    protected function selfCheck()
    {
        $homeCode = $this->probeCode(home_url('/'));

        if ($homeCode === null) {
            return ['safe' => false, 'reason' => 'self_check_home_unreachable'];
        }

        if ($homeCode >= 400) {
            return ['safe' => false, 'reason' => 'self_check_home_error'];
        }

        return ['safe' => true, 'reason' => $this->probeUploadsCanary()];
    }

    protected function probeUploadsCanary()
    {
        if ($this->firewallBlocksUploadsPhp()) {
            return 'ok';
        }

        $upload = wp_upload_dir();

        if (!is_array($upload) || empty($upload['basedir']) || empty($upload['baseurl']) || !empty($upload['error'])) {
            return 'self_check_canary_unavailable';
        }

        $canary = $this->createCanary($upload);

        if ($canary === null) {
            return 'self_check_canary_unwritable';
        }

        try {
            $code = $this->probeCode($canary['url']);

            if ($code === null) {
                return 'self_check_canary_unavailable';
            }

            if ($code === 403) {
                return 'ok';
            }

            if ($code >= 300 && $code < 400) {
                return 'self_check_canary_redirected';
            }

            // The body is not read here, so this says the file was served, not
            // that PHP ran it. probeUploadsPhpExecution() settles that later.
            return $code === 200 ? 'self_check_canary_served' : 'self_check_canary_unexpected';
        } finally {
            $this->deleteCanary($canary);
        }
    }

    /**
     * @return string blocked|executed|served_raw|unknown
     */
    public function probeUploadsPhpExecution()
    {
        $signature = $this->rulesSignature();
        $cached = get_transient(self::UPLOADS_PROBE_TRANSIENT);

        if (is_array($cached) && isset($cached['signature'], $cached['state']) && $cached['signature'] === $signature) {
            return $cached['state'];
        }

        $state = $this->measureUploadsPhpExecution();

        $ttl = $state === 'unknown' ? DAY_IN_SECONDS : 12 * HOUR_IN_SECONDS;

        set_transient(self::UPLOADS_PROBE_TRANSIENT, ['signature' => $signature, 'state' => $state], $ttl);

        return $state;
    }

    protected function autoPrependFile()
    {
        return (string) ini_get('auto_prepend_file');
    }

    protected function firewallBlocksUploadsPhp()
    {
        if (stripos($this->autoPrependFile(), 'mu-plugin-ap.php') === false) {
            return false;
        }

        if ((int) get_option('patchstack_license_activated', 0) !== 1
            || (int) get_option('patchstack_basic_firewall', 0) !== 1
            || (int) get_option('patchstack_license_free', 1) !== 0) {
            return false;
        }

        $rules = get_option('patchstack_firewall_rules_v3_ap', '');

        return is_string($rules) && preg_match('~uploads.{0,80}php~is', $rules) === 1;
    }

    protected function rulesSignature()
    {
        $uploadsPath = $this->getUploadsPath();
        $uploads = '';

        if ($uploadsPath !== null && file_exists($uploadsPath) && is_readable($uploadsPath)) {
            $contents = file_get_contents($uploadsPath);
            $uploads = is_string($contents) ? $contents : '';
        }

        return md5($this->getContents() . '|' . $uploads);
    }

    protected function measureUploadsPhpExecution()
    {
        if ($this->firewallBlocksUploadsPhp()) {
            return 'blocked';
        }

        $upload = wp_upload_dir();

        if (!is_array($upload) || empty($upload['basedir']) || empty($upload['baseurl']) || !empty($upload['error'])) {
            return 'unknown';
        }

        $canary = $this->createCanary($upload);

        if ($canary === null) {
            return 'unknown';
        }

        try {
            $control = $this->probeResponse($canary['controlUrl']);

            if ($control === null || $control['code'] !== 200 || strpos($control['body'], self::CANARY_OUTPUT) === false) {
                return 'unknown';
            }

            $response = $this->probeResponse($canary['url']);

            if ($response === null) {
                return 'unknown';
            }

            if ($response['code'] !== 200) {
                return 'blocked';
            }

            if (strpos($response['body'], self::CANARY_OUTPUT) !== false) {
                return 'executed';
            }

            if (strpos($response['body'], self::CANARY_SOURCE) !== false) {
                return 'served_raw';
            }

            return 'unknown';
        } finally {
            $this->deleteCanary($canary);
        }
    }

    protected function createCanary($upload)
    {
        $dir = rtrim($upload['basedir'], '/\\') . '/' . self::CANARY_DIRNAME;

        if (!wp_mkdir_p($dir)) {
            return null;
        }

        $this->sweepCanaryDirectory($dir);

        $name = 'wp-umbrella-canary-' . uniqid();
        $path = $dir . '/' . $name . '.php';
        $controlPath = $dir . '/' . $name . '.txt';

        $created = file_put_contents($path, self::CANARY_SOURCE);

        if ($created === false) {
            return null;
        }

        if (file_put_contents($controlPath, self::CANARY_OUTPUT) === false) {
            wp_delete_file($path);

            return null;
        }

        $baseUrl = rtrim($upload['baseurl'], '/\\') . '/' . self::CANARY_DIRNAME;

        return [
            'dir' => $dir,
            'path' => $path,
            'controlPath' => $controlPath,
            'url' => $baseUrl . '/' . $name . '.php',
            'controlUrl' => $baseUrl . '/' . $name . '.txt',
        ];
    }

    /**
     * Cleanup runs in a finally block, which a fatal or a timeout skips.
     */
    protected function sweepCanaryDirectory($dir)
    {
        $leftovers = glob($dir . '/wp-umbrella-canary-*');

        if (!is_array($leftovers)) {
            return;
        }

        foreach ($leftovers as $leftover) {
            if (is_file($leftover) && filemtime($leftover) < time() - HOUR_IN_SECONDS) {
                wp_delete_file($leftover);
            }
        }
    }

    protected function deleteCanary($canary)
    {
        wp_delete_file($canary['path']);
        wp_delete_file($canary['controlPath']);
        @rmdir($canary['dir']);
    }

    protected function probeCode($url)
    {
        $response = $this->probeResponse($url);

        return $response === null ? null : $response['code'];
    }

    protected function probeResponse($url)
    {
        $url = add_query_arg('wpu_probe', uniqid(), $url);

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'redirection' => 0,
            'sslverify' => apply_filters('https_local_ssl_verify', false),
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        return [
            'code' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        ];
    }

    protected function restore($path, $snapshot)
    {
        if ($snapshot === null) {
            if (file_exists($path)) {
                wp_delete_file($path);
            }

            return;
        }

        file_put_contents($path, $snapshot);
    }

    public function cleanUmbrellaBlock()
    {
        $result = $this->cleanUmbrellaBlockFiles();

        if ($result['status'] === 'error') {
            return $result;
        }

        wp_umbrella_get_service('HardeningSettings')->clearBlockState();

        return $result;
    }

    /**
     * The file side alone, so uninstall.php can run it without the container.
     */
    public function cleanUmbrellaBlockFiles()
    {
        $result = $this->runCleanup([$this, 'cleanRootBlock']);
        $result['uploads'] = $this->runCleanup([$this, 'cleanUploadsBlock']);
        $result['headers'] = $this->runCleanup([$this, 'cleanSecurityHeadersBlock']);

        return $result;
    }

    protected function runCleanup(callable $cleanup)
    {
        try {
            return $cleanup();
        } catch (\Throwable $e) {
            return ['status' => 'error', 'reason' => 'exception'];
        }
    }

    protected function cleanRootBlock()
    {
        $path = $this->getPath();

        if (!file_exists($path)) {
            return ['status' => 'noop', 'reason' => 'no_file'];
        }

        if (!$this->hasUmbrellaBlock()) {
            return ['status' => 'noop', 'reason' => 'no_block'];
        }

        if (!is_writable($path)) {
            return ['status' => 'error', 'reason' => 'not_writable'];
        }

        $written = file_put_contents($path, $this->stripBlock($this->getContents()));

        return $written !== false ? ['status' => 'ok'] : ['status' => 'error', 'reason' => 'write_failed'];
    }

    protected function stripBlock($contents, $marker = self::MARKER)
    {
        $begin = '# BEGIN ' . $marker;
        $end = '# END ' . $marker;

        $lines = preg_split('/\r\n|\r|\n/', $contents);
        $result = [];
        $inside = false;

        foreach ($lines as $line) {
            if (!$inside && trim($line) === $begin) {
                $inside = true;
                continue;
            }

            if ($inside) {
                if (trim($line) === $end) {
                    $inside = false;
                }
                continue;
            }

            $result[] = $line;
        }

        $output = rtrim(implode("\n", $result));

        return $output === '' ? '' : $output . "\n";
    }
}
