<?php
/**
 * Database Migration and Auto-Seeding Manager
 *
 * Automatically handles:
 * 1. Initial database seeding on first startup (if database is empty).
 * 2. Incremental schema migrations on subsequent versions.
 * 3. Concurrency protection using MySQL advisory locks.
 * 4. Zero-overhead fast-path checks for up-to-date databases.
 */

class MigrationManager {
    /**
     * Cache flag to avoid repeating the check within the same PHP process.
     */
    private static bool $checkedInThisProcess = false;

    /**
     * Optional directory override for marker files (defaults to sys_get_temp_dir()).
     */
    private static ?string $markerDirectory = null;

    /**
     * Retrieve list of registered migrations in chronological execution order.
     *
     * @return array<string, callable>
     */
    public static function getMigrations(): array {
        return [
            '2.0.0' => [self::class, 'migration200'],
            '2.0.1' => [self::class, 'migration201'],
            '2.0.2' => [self::class, 'migration202'],
            '2.0.3' => [self::class, 'migration203'],
            '2.0.4' => [self::class, 'migration204'],
        ];
    }

    /**
     * Get the latest target schema version.
     */
    public static function getLatestVersion(): string {
        $migrations = static::getMigrations();
        $keys = array_keys($migrations);
        return (string)end($keys);
    }

    /**
     * Get the directory used to store migration marker files.
     */
    public static function getMarkerDirectory(): string {
        return self::$markerDirectory !== null ? self::$markerDirectory : sys_get_temp_dir();
    }

    /**
     * Override the directory used to store migration marker files (primarily for tests).
     * Pass null to restore the default sys_get_temp_dir().
     */
    public static function setMarkerDirectory(?string $directory): void {
        self::$markerDirectory = $directory;
    }

    /**
     * Compute the versioned, connection-scoped marker file path.
     */
    public static function getMarkerFilePath(?string $prefix = null, ?string $version = null): string {
        $host = defined('DATABASE_HOST') ? (string)DATABASE_HOST : 'localhost';
        $port = defined('DATABASE_PORT') ? (string)(int)DATABASE_PORT : '3306';
        $name = defined('DATABASE_NAME') ? (string)DATABASE_NAME : 'qrcode';
        $resolvedPrefix = $prefix !== null ? $prefix : (defined('DATABASE_PREFIX') ? (string)DATABASE_PREFIX : '');
        $resolvedVersion = $version !== null ? $version : static::getLatestVersion();

        $keyMaterial = implode("\0", [$host, $port, $name, $resolvedPrefix, $resolvedVersion]);
        $hash = hash('sha256', $keyMaterial);
        $dir = rtrim(self::getMarkerDirectory(), DIRECTORY_SEPARATOR);

        return $dir . DIRECTORY_SEPARATOR . 'php_dynamic_qrcode_schema_' . $hash . '.marker';
    }

    /**
     * Reset both in-process and local filesystem migration cache state.
     * Useful for tests and explicit upgrades via src/upgrade/upgrade.php.
     */
    public static function resetCache(?string $prefix = null, ?string $version = null): void {
        self::$checkedInThisProcess = false;

        $markerPath = static::getMarkerFilePath($prefix, $version);
        if (is_file($markerPath)) {
            @unlink($markerPath);
        }
        clearstatcache(true, $markerPath);
    }

    /**
     * Check whether a valid local marker file exists for the target schema version.
     */
    protected static function hasValidMarkerFile(string $prefix, string $version): bool {
        $markerPath = static::getMarkerFilePath($prefix, $version);
        if (!is_file($markerPath)) {
            return false;
        }

        $content = @file_get_contents($markerPath);
        if ($content === false) {
            return false;
        }

        return trim($content) === $version;
    }

    /**
     * Atomically write the local marker file after verifying the schema is up to date.
     * Falls back safely (returns false without throwing) if the temp directory is not writable.
     */
    protected static function writeMarkerFile(string $prefix, string $version): bool {
        $dir = self::getMarkerDirectory();
        if ($dir === '' || !is_dir($dir) || !is_writable($dir)) {
            return false;
        }

        $markerPath = static::getMarkerFilePath($prefix, $version);
        try {
            $suffix = bin2hex(random_bytes(8));
        } catch (\Throwable $e) {
            $suffix = str_replace('.', '', uniqid('', true));
        }

        $tmpPath = $markerPath . '.tmp.' . getmypid() . '.' . $suffix;
        $written = @file_put_contents($tmpPath, $version . "\n", LOCK_EX);
        if ($written === false) {
            @unlink($tmpPath);
            return false;
        }

        @chmod($tmpPath, 0644);

        if (!@rename($tmpPath, $markerPath)) {
            @unlink($tmpPath);
            return false;
        }

        clearstatcache(true, $markerPath);
        return true;
    }

    /**
     * Acquire database advisory lock.
     */
    public static function acquireLock(\mysqli $conn, string $prefix, int $timeout = 30): bool {
        $lockName = 'migration_lock_' . md5(DATABASE_NAME . '_' . $prefix);
        $res = $conn->query("SELECT GET_LOCK('{$lockName}', {$timeout}) AS `acquired`");
        if ($res) {
            $row = $res->fetch_assoc();
            $acquired = ((int)($row['acquired'] ?? 0) === 1);
            $res->close();
            return $acquired;
        }
        return false;
    }

    /**
     * Release database advisory lock.
     */
    public static function releaseLock(\mysqli $conn, string $prefix): void {
        $lockName = 'migration_lock_' . md5(DATABASE_NAME . '_' . $prefix);
        $conn->query("SELECT RELEASE_LOCK('{$lockName}')");
    }

    /**
     * Ensure the database schema is initialized and all migrations are applied.
     * Safe to call on every request; uses an indexed query and in-process caching.
     *
     * @param \mysqli|null $conn Optional active database connection (e.g. from MysqliDb).
     * @param callable|null $logger Optional logging callback: function(string $message): void
     * @param int|null $operatorId Optional default operator ID for unassigned records during v1 migration
     * @return void
     */
    public static function ensureMigrated(?\mysqli $conn = null, ?callable $logger = null, ?int $operatorId = null): void {
        if (self::$checkedInThisProcess) {
            return;
        }

        $prefix = defined('DATABASE_PREFIX') ? (string)DATABASE_PREFIX : '';
        $latestVersion = static::getLatestVersion();

        if (static::hasValidMarkerFile($prefix, $latestVersion)) {
            self::$checkedInThisProcess = true;
            return;
        }

        $shouldClose = false;
        if ($conn === null) {
            $conn = self::createConnection();
            $shouldClose = true;
        }

        if (!$conn) {
            $msg = "Unable to establish database connection for migration check.";
            self::log($logger, "Warning: " . $msg);
            throw new \RuntimeException($msg);
        }

        try {
            $verTable = $prefix . 'schema_version';

            // Fast path: check if schema_version exists and has the latest version recorded
            try {
                $fastCheck = $conn->query("SELECT 1 FROM `{$verTable}` WHERE `version` = '" . $conn->real_escape_string($latestVersion) . "' LIMIT 1");
                if ($fastCheck && $fastCheck->num_rows > 0) {
                    $fastCheck->close();
                    self::$checkedInThisProcess = true;
                    static::writeMarkerFile($prefix, $latestVersion);
                    return;
                }
                if ($fastCheck) {
                    $fastCheck->close();
                }
            } catch (\Throwable $e) {
                // Table does not exist yet; proceed to migration/seed
            }

            // Lock to avoid race conditions when multiple workers start simultaneously
            $lockAcquired = self::acquireLock($conn, $prefix, 30);
            if (!$lockAcquired) {
                $msg = "Unable to acquire database migration lock (timed out or query failed).";
                self::log($logger, "Warning: " . $msg);
                throw new \RuntimeException($msg);
            }

            try {
                // Double-checked verification inside lock
                try {
                    $verCheck = $conn->query("SELECT 1 FROM `{$verTable}` WHERE `version` = '" . $conn->real_escape_string($latestVersion) . "' LIMIT 1");
                    if ($verCheck && $verCheck->num_rows > 0) {
                        $verCheck->close();
                        self::$checkedInThisProcess = true;
                        static::writeMarkerFile($prefix, $latestVersion);
                        return;
                    }
                    if ($verCheck) {
                        $verCheck->close();
                    }
                } catch (\Throwable $e) {
                    // Table does not exist yet
                }

                // Check if database is empty
                if (self::isDatabaseEmpty($conn, $prefix)) {
                    static::seedDatabase($conn, $prefix, $logger);
                    self::$checkedInThisProcess = true;
                    static::writeMarkerFile($prefix, $latestVersion);
                } else {
                    // Check if genuine legacy v1 database (needs 2.0.0 migration with operator assignment)
                    if (self::isLegacyV1Database($conn, $prefix)) {
                        self::log($logger, "Notice: Legacy v1 database detected. Automatic migration to 2.0.0 skipped; please run 'php upgrade/upgrade.php' (or 'docker compose run --rm php-dynamic-qrcode php upgrade/upgrade.php') to complete upgrade and assign QR code ownership.");
                        error_log("Notice: Legacy v1 database detected. Automatic migration to 2.0.0 skipped; please run 'php upgrade/upgrade.php' to complete upgrade and assign QR code ownership.");
                        return;
                    }

                    // If not a legacy v1 database, verify all core tables and the baseline version exist.
                    // If any core table is missing or 2.0.0 baseline is unrecorded, repair missing tables and complete 2.0.0 baseline.
                    if (!self::hasAllCoreTables($conn, $prefix) || !self::hasVersionRecord($conn, $prefix, '2.0.0')) {
                        self::log($logger, "Partially initialized database detected. Recovering core schema...");

                        $usersHadRows = self::usersTableHasRows($conn, $prefix);
                        self::seedMissingCoreTables($conn, $prefix, $logger);
                        self::repairUsersSchema($conn, $prefix, $logger);

                        if (!$usersHadRows && !self::usersTableHasRows($conn, $prefix)) {
                            self::provisionDefaultSuperadmin($conn, $prefix, $logger);
                        } else {
                            self::log($logger, "Users table already contains rows; skipping default superadmin provisioning.");
                        }

                        if (!self::hasVersionRecord($conn, $prefix, '2.0.0')) {
                            self::log($logger, "Completing migration 2.0.0 for baseline schema...");
                            self::migration200($conn, $prefix, $logger, $operatorId);
                            self::recordVersion($conn, $prefix, '2.0.0');
                        }
                    }

                    // Run incremental migrations (2.0.1+, etc.)
                    static::executePendingMigrations($conn, $prefix, $logger, $operatorId);
                    self::$checkedInThisProcess = true;
                    static::writeMarkerFile($prefix, $latestVersion);
                }
            } finally {
                self::releaseLock($conn, $prefix);
            }
        } catch (\Throwable $e) {
            self::log($logger, "Database migration/seed error: " . $e->getMessage());
            error_log("Database migration/seed error: " . $e->getMessage());
            throw $e;
        } finally {
            if ($shouldClose && $conn) {
                $conn->close();
            }
        }
    }

    /**
     * Check if an existing database is a genuine legacy v1 database.
     * A genuine v1 database has legacy v1 structures (admin_accounts table,
     * legacy column names user_name/admin_type, or dynamic/static tables without id_owner).
     */
    public static function isLegacyV1Database(\mysqli $conn, string $prefix): bool {
        // If 2.0.0 is already recorded, it is definitely not an unmigrated v1 database
        if (self::hasVersionRecord($conn, $prefix, '2.0.0')) {
            return false;
        }

        // 1. If admin_accounts table exists, it is definitively a legacy v1 database
        $adminTable = $prefix . 'admin_accounts';
        if (self::tableExists($conn, $adminTable)) {
            return true;
        }

        // 2. If users table exists, check for legacy v1 column names or missing v2 columns
        $usersTable = $prefix . 'users';
        if (self::tableExists($conn, $usersTable)) {
            if (self::columnExists($conn, $usersTable, 'user_name') || self::columnExists($conn, $usersTable, 'admin_type')) {
                return true;
            }
            if (!self::columnExists($conn, $usersTable, 'session_version')) {
                return true;
            }
        }

        // 3. If dynamic_qrcodes exists, check if it lacks id_owner
        $dynTable = $prefix . 'dynamic_qrcodes';
        if (self::tableExists($conn, $dynTable) && !self::columnExists($conn, $dynTable, 'id_owner')) {
            return true;
        }

        // 4. If static_qrcodes exists, check if it lacks id_owner
        $statTable = $prefix . 'static_qrcodes';
        if (self::tableExists($conn, $statTable) && !self::columnExists($conn, $statTable, 'id_owner')) {
            return true;
        }

        return false;
    }

    /**
     * Check if a specific version is recorded in schema_version table.
     */
    public static function hasVersionRecord(\mysqli $conn, string $prefix, string $version): bool {
        $verTable = $prefix . 'schema_version';
        try {
            $res = $conn->query("SELECT 1 FROM `{$verTable}` WHERE `version` = '" . $conn->real_escape_string($version) . "' LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $res->close();
                return true;
            }
            if ($res) {
                $res->close();
            }
        } catch (\Throwable $e) {
            // Table does not exist
        }
        return false;
    }

    /**
     * Verify whether all core application tables exist in the database.
     */
    public static function hasAllCoreTables(\mysqli $conn, string $prefix): bool {
        $requiredTables = [
            $prefix . 'users',
            $prefix . 'dynamic_qrcodes',
            $prefix . 'static_qrcodes',
            $prefix . 'login_attempts',
            $prefix . 'schema_version'
        ];

        $escaped = array_map(function($t) use ($conn) {
            return "'" . $conn->real_escape_string($t) . "'";
        }, $requiredTables);

        $sql = "SELECT COUNT(*) AS `cnt` FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . implode(',', $escaped) . ")";
        $res = $conn->query($sql);
        if ($res !== false) {
            $row = $res->fetch_assoc();
            $cnt = (int)($row['cnt'] ?? 0);
            $res->close();
            return $cnt === count($requiredTables);
        }

        foreach ($requiredTables as $table) {
            if (!self::tableExists($conn, $table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if a specific table exists in the current database.
     */
    public static function tableExists(\mysqli $conn, string $tableName): bool {
        $sql = "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $conn->real_escape_string($tableName) . "' LIMIT 1";
        $res = $conn->query($sql);
        if ($res !== false) {
            $exists = ($res->num_rows > 0);
            $res->close();
            return $exists;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tableName);
        $check = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($escaped) . "'");
        if ($check && $check->num_rows > 0) {
            $check->close();
            return true;
        }
        if ($check) {
            $check->close();
        }
        return false;
    }

    /**
     * Check if a specific column exists in a given table.
     */
    public static function columnExists(\mysqli $conn, string $tableName, string $columnName): bool {
        $sql = "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $conn->real_escape_string($tableName) . "' AND COLUMN_NAME = '" . $conn->real_escape_string($columnName) . "' LIMIT 1";
        $res = $conn->query($sql);
        if ($res !== false) {
            $exists = ($res->num_rows > 0);
            $res->close();
            return $exists;
        }

        $check = $conn->query("SHOW COLUMNS FROM `{$tableName}` LIKE '" . $conn->real_escape_string($columnName) . "'");
        if ($check && $check->num_rows > 0) {
            $check->close();
            return true;
        }
        if ($check) {
            $check->close();
        }
        return false;
    }

    /**
     * Establish a database connection with retry logic for container startup.
     */
    public static function createConnection(int $maxRetries = 3, int $retryDelaySeconds = 1): ?\mysqli {
        if (function_exists('mysqli_report')) {
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        $host = defined('DATABASE_HOST') ? DATABASE_HOST : 'localhost';
        $user = defined('DATABASE_USER') ? DATABASE_USER : 'root';
        $pass = defined('DATABASE_PASSWORD') ? DATABASE_PASSWORD : '';
        $name = defined('DATABASE_NAME') ? DATABASE_NAME : 'qrcode';
        $port = defined('DATABASE_PORT') ? (int)DATABASE_PORT : 3306;
        $charset = defined('DATABASE_CHARSET') ? DATABASE_CHARSET : 'utf8mb4';

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $conn = @new \mysqli($host, $user, $pass, $name, $port);
                if (!$conn->connect_errno) {
                    $conn->set_charset($charset);
                    return $conn;
                }
            } catch (\Throwable $e) {
                // Wait and retry for transient startup delay
            }

            if ($attempt < $maxRetries) {
                sleep($retryDelaySeconds);
            }
        }

        return null;
    }

    /**
     * Check if the database contains no application tables.
     */
    public static function isDatabaseEmpty(\mysqli $conn, string $prefix): bool {
        $candidates = [
            $prefix . 'users',
            $prefix . 'admin_accounts',
            $prefix . 'dynamic_qrcodes',
            $prefix . 'static_qrcodes',
            $prefix . 'schema_version'
        ];

        // 1. Try information_schema lookup
        $escaped = array_map(function($t) use ($conn) {
            return "'" . $conn->real_escape_string($t) . "'";
        }, $candidates);

        $sql = "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . implode(',', $escaped) . ") LIMIT 1";
        $res = $conn->query($sql);
        if ($res !== false) {
            $hasTable = ($res->num_rows > 0);
            $res->close();
            return !$hasTable;
        }

        // 2. Fallback using SHOW TABLES with properly escaped wildcards
        foreach ($candidates as $table) {
            $escapedTable = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $table);
            $check = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($escapedTable) . "'");
            if ($check && $check->num_rows > 0) {
                $check->close();
                return false;
            }
            if ($check) {
                $check->close();
            }
        }

        return true;
    }

    /**
     * Check if the users table contains at least one row.
     */
    public static function usersTableHasRows(\mysqli $conn, string $prefix): bool {
        $usersTable = $prefix . 'users';
        if (!self::tableExists($conn, $usersTable)) {
            return false;
        }
        try {
            $res = $conn->query("SELECT 1 FROM `{$usersTable}` LIMIT 1");
            if ($res) {
                $hasRows = ($res->num_rows > 0);
                $res->close();
                return $hasRows;
            }
        } catch (\Throwable $e) {
            // Table doesn't exist or query failed
        }
        return false;
    }

    /**
     * Record a schema version in the schema_version table.
     */
    public static function recordVersion(\mysqli $conn, string $prefix, string $version): void {
        $verTable = $prefix . 'schema_version';
        $insStmt = $conn->prepare("INSERT INTO `{$verTable}` (`version`, `applied_at`) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE `applied_at` = NOW()");
        if (!$insStmt) {
            throw new \RuntimeException("Failed preparing schema_version record query: " . $conn->error);
        }
        $insStmt->bind_param('s', $version);
        if (!$insStmt->execute()) {
            $err = $insStmt->error;
            $insStmt->close();
            throw new \RuntimeException("Failed recording schema version {$version}: " . $err);
        }
        $insStmt->close();
    }

    /**
     * Repair the users table schema so all required columns exist.
     */
    public static function repairUsersSchema(\mysqli $conn, string $prefix, ?callable $logger = null): void {
        $usersTable = $prefix . 'users';
        if (!self::tableExists($conn, $usersTable)) {
            return;
        }

        $colCheck = $conn->query("SHOW COLUMNS FROM `{$usersTable}` LIKE 'user_name'");
        if ($colCheck && $colCheck->num_rows > 0) {
            self::executeQuery($conn, "ALTER TABLE `{$usersTable}` CHANGE `user_name` `username` VARCHAR(50) NOT NULL", "Failed renaming user_name to username in {$usersTable}");
            self::log($logger, "Renamed column user_name to username in {$usersTable}.");
        }
        if ($colCheck) $colCheck->close();

        $typeCheck = $conn->query("SHOW COLUMNS FROM `{$usersTable}` LIKE 'admin_type'");
        if ($typeCheck && $typeCheck->num_rows > 0) {
            self::executeQuery($conn, "ALTER TABLE `{$usersTable}` CHANGE `admin_type` `type` VARCHAR(10) NOT NULL", "Failed renaming admin_type to type in {$usersTable}");
            self::log($logger, "Renamed column admin_type to type in {$usersTable}.");
        }
        if ($typeCheck) $typeCheck->close();

        $mcpCheck = $conn->query("SHOW COLUMNS FROM `{$usersTable}` LIKE 'must_change_password'");
        if ($mcpCheck && $mcpCheck->num_rows === 0) {
            self::executeQuery($conn, "ALTER TABLE `{$usersTable}` ADD `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `type`", "Failed adding must_change_password to {$usersTable}");
            self::log($logger, "Added must_change_password column to {$usersTable}.");
        }
        if ($mcpCheck) $mcpCheck->close();

        $svCheck = $conn->query("SHOW COLUMNS FROM `{$usersTable}` LIKE 'session_version'");
        if ($svCheck && $svCheck->num_rows === 0) {
            self::executeQuery($conn, "ALTER TABLE `{$usersTable}` ADD `session_version` INT(11) NOT NULL DEFAULT 1 AFTER `must_change_password`", "Failed adding session_version to {$usersTable}");
            self::log($logger, "Added session_version column to {$usersTable}.");
        }
        if ($svCheck) $svCheck->close();
    }

    /**
     * Provision the default superadmin user account.
     */
    public static function provisionDefaultSuperadmin(\mysqli $conn, string $prefix, ?callable $logger = null): void {
        $usersTable = $prefix . 'users';
        $superadminHash = '$2y$10$xpZc5KC.aU2XHkcqhuZGFuAnqmtL4Unt8MysOyylceq.19XIyoZpG';
        $stmt = $conn->prepare("INSERT INTO `{$usersTable}` (`id`, `username`, `password`, `series_id`, `remember_token`, `expires`, `type`, `must_change_password`, `session_version`) VALUES (1, 'superadmin', ?, NULL, NULL, NULL, 'super', 1, 1) ON DUPLICATE KEY UPDATE `id` = `id`");
        if (!$stmt) {
            throw new \RuntimeException("Failed preparing superadmin seed query: " . $conn->error);
        }
        $stmt->bind_param('s', $superadminHash);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new \RuntimeException("Failed executing superadmin seed: " . $err);
        }
        $stmt->close();
        self::log($logger, "Provisioned default superadmin account.");
    }

    /**
     * Create any missing core application tables using CREATE TABLE IF NOT EXISTS.
     */
    public static function seedMissingCoreTables(\mysqli $conn, string $prefix, ?callable $logger = null): void {
        // 1. Users table
        $usersTable = $prefix . 'users';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$usersTable}` (
          `id` int(25) NOT NULL AUTO_INCREMENT,
          `username` varchar(50) NOT NULL,
          `password` varchar(255) NOT NULL,
          `series_id` varchar(60) DEFAULT NULL,
          `remember_token` varchar(255) DEFAULT NULL,
          `expires` datetime DEFAULT NULL,
          `type` varchar(10) NOT NULL,
          `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
          `session_version` int(11) NOT NULL DEFAULT 1,
          PRIMARY KEY (`id`),
          UNIQUE KEY `username` (`username`),
          KEY `idx_series_id` (`series_id`),
          KEY `idx_type` (`type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating users table");

        // 2. Dynamic QR table
        $dynTable = $prefix . 'dynamic_qrcodes';
        $fkDyn = 'fk_' . ($prefix !== '' ? $prefix : '') . 'dynamic_owner';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$dynTable}` (
          `id` int(10) NOT NULL AUTO_INCREMENT,
          `id_owner` int(25) NULL DEFAULT NULL,
          `filename` varchar(45) NOT NULL,
          `format` varchar(45) DEFAULT NULL,
          `identifier` varchar(32) NOT NULL,
          `link` varchar(500) DEFAULT NULL,
          `qrcode` varchar(60) DEFAULT NULL,
          `scan` int(11) NOT NULL DEFAULT '0',
          `state` varchar(20) NOT NULL DEFAULT 'enable',
          `created_by` int(10) unsigned NOT NULL DEFAULT '0',
          `created_at` timestamp NULL DEFAULT NULL,
          `updated_by` int(10) unsigned NOT NULL DEFAULT '0',
          `updated_at` timestamp NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `idx_identifier` (`identifier`),
          KEY `id_owner` (`id_owner`),
          KEY `idx_created_at_scan` (`created_at`, `scan`),
          KEY `idx_owner_created_at_scan` (`id_owner`, `created_at`, `scan`),
          KEY `idx_filename` (`filename`),
          KEY `idx_updated_at` (`updated_at`),
          KEY `idx_owner_filename` (`id_owner`, `filename`),
          KEY `idx_owner_updated_at` (`id_owner`, `updated_at`),
          CONSTRAINT `{$fkDyn}` FOREIGN KEY (`id_owner`) REFERENCES `{$usersTable}` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating dynamic_qrcodes table");

        // 3. Static QR table
        $statTable = $prefix . 'static_qrcodes';
        $fkStat = 'fk_' . ($prefix !== '' ? $prefix : '') . 'static_owner';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$statTable}` (
          `id` int(10) NOT NULL AUTO_INCREMENT,
          `id_owner` int(25) NULL DEFAULT NULL,
          `filename` varchar(45) NOT NULL,
          `format` varchar(45) DEFAULT NULL,
          `type` varchar(45) DEFAULT NULL,
          `content` mediumtext,
          `qrcode` varchar(60) DEFAULT NULL,
          `state` varchar(20) NOT NULL DEFAULT 'enable',
          `created_by` int(10) unsigned NOT NULL DEFAULT '0',
          `created_at` timestamp NULL DEFAULT NULL,
          `updated_by` int(10) unsigned NOT NULL DEFAULT '0',
          `updated_at` timestamp NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `id_owner` (`id_owner`),
          KEY `idx_created_at` (`created_at`),
          KEY `idx_owner_created_at` (`id_owner`, `created_at`),
          KEY `idx_filename` (`filename`),
          KEY `idx_type` (`type`),
          KEY `idx_updated_at` (`updated_at`),
          KEY `idx_owner_filename` (`id_owner`, `filename`),
          KEY `idx_owner_type` (`id_owner`, `type`),
          KEY `idx_owner_updated_at` (`id_owner`, `updated_at`),
          CONSTRAINT `{$fkStat}` FOREIGN KEY (`id_owner`) REFERENCES `{$usersTable}` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating static_qrcodes table");

        // 4. Login attempts table
        $laTable = $prefix . 'login_attempts';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$laTable}` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `ip_address` varchar(45) NOT NULL,
          `username` varchar(50) NOT NULL,
          `attempted_at` datetime NOT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_ip_time` (`ip_address`, `attempted_at`),
          KEY `idx_user_time` (`username`, `attempted_at`),
          KEY `idx_user_ip_time` (`username`, `ip_address`, `attempted_at`),
          KEY `idx_attempted_at` (`attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating login_attempts table");

        // 5. Schema version table
        $verTable = $prefix . 'schema_version';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$verTable}` (
          `version` varchar(20) NOT NULL,
          `applied_at` datetime NOT NULL,
          PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating schema_version table");
    }

    /**
     * Seed initial database schema and default superadmin user.
     */
    public static function seedDatabase(\mysqli $conn, string $prefix, ?callable $logger = null): void {
        self::log($logger, "Seeding initial schema and default data...");

        self::seedMissingCoreTables($conn, $prefix, $logger);
        self::provisionDefaultSuperadmin($conn, $prefix, $logger);

        // Mark all registered migrations as applied
        $migrations = static::getMigrations();
        foreach (array_keys($migrations) as $vName) {
            self::recordVersion($conn, $prefix, $vName);
        }

        self::log($logger, "Database seeded successfully. Superadmin account provisioned.");
    }

    /**
     * Run all unapplied migrations under database-wide advisory lock.
     */
    public static function runMigrations(\mysqli $conn, string $prefix, ?callable $logger = null, ?int $operatorId = null): void {
        $lockAcquired = self::acquireLock($conn, $prefix, 30);
        if (!$lockAcquired) {
            throw new \RuntimeException("Unable to acquire database migration lock (timed out or query failed).");
        }

        try {
            static::executePendingMigrations($conn, $prefix, $logger, $operatorId);
        } finally {
            self::releaseLock($conn, $prefix);
        }
    }

    /**
     * Execute unapplied migrations in chronological sequence.
     */
    protected static function executePendingMigrations(\mysqli $conn, string $prefix, ?callable $logger = null, ?int $operatorId = null): void {
        $verTable = $prefix . 'schema_version';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$verTable}` (
          `version` varchar(20) NOT NULL,
          `applied_at` datetime NOT NULL,
          PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed verifying schema_version table");

        $applied = [];
        $res = $conn->query("SELECT `version` FROM `{$verTable}`");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $applied[] = $row['version'];
            }
            $res->close();
        }

        $migrations = static::getMigrations();
        $executed = 0;

        foreach ($migrations as $version => $callback) {
            if (!in_array($version, $applied, true)) {
                self::log($logger, "Running migration {$version}...");
                call_user_func($callback, $conn, $prefix, $logger, $operatorId);

                self::recordVersion($conn, $prefix, $version);
                self::log($logger, "Migration {$version} applied successfully.");
                $executed++;
            }
        }

        if ($executed === 0) {
            self::log($logger, "Database schema is up to date (version " . static::getLatestVersion() . ").");
        }
    }

    /**
     * Migration 2.0.0: Rename admin_accounts to users, add auth/ownership columns, backfill ownership.
     */
    public static function migration200(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
        $usersTable = $prefix . 'users';
        $adminTable = $prefix . 'admin_accounts';
        $dynTable = $prefix . 'dynamic_qrcodes';
        $statTable = $prefix . 'static_qrcodes';

        // 1. Create table snapshots for safety before modifying schema
        $snapshotTables = [$adminTable, $usersTable, $dynTable, $statTable];
        foreach ($snapshotTables as $tName) {
            $tCheck = $conn->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $conn->real_escape_string($tName) . "' LIMIT 1");
            if ($tCheck && $tCheck->num_rows > 0) {
                $tCheck->close();
                $backupName = $tName . '_backup_v1';
                $bCheck = $conn->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $conn->real_escape_string($backupName) . "' LIMIT 1");
                if (!$bCheck || $bCheck->num_rows === 0) {
                    if ($conn->query("CREATE TABLE `{$backupName}` LIKE `{$tName}`") === TRUE) {
                        $copyRes = $conn->query("INSERT INTO `{$backupName}` SELECT * FROM `{$tName}`");
                        if ($copyRes === TRUE) {
                            self::log($logger, "Created backup snapshot: {$backupName}");
                        } else {
                            $copyErr = $conn->error;
                            try {
                                $conn->query("DROP TABLE IF EXISTS `{$backupName}`");
                            } catch (\Throwable $dropEx) {}
                            throw new \RuntimeException("Failed to copy rows into snapshot table `{$backupName}`: " . $copyErr);
                        }
                    } else {
                        throw new \RuntimeException("Failed to create snapshot table `{$backupName}`: " . $conn->error);
                    }
                }
                if ($bCheck) $bCheck->close();
            } elseif ($tCheck) {
                $tCheck->close();
            }
        }

        // 2. Rename admin_accounts to users if needed
        $uCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($usersTable) . "'");
        $hasUsers = ($uCheck && $uCheck->num_rows > 0);
        if ($uCheck) $uCheck->close();

        $aCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($adminTable) . "'");
        $hasAdmin = ($aCheck && $aCheck->num_rows > 0);
        if ($aCheck) $aCheck->close();

        if (!$hasUsers && $hasAdmin) {
            self::executeQuery($conn, "ALTER TABLE `{$adminTable}` RENAME TO `{$usersTable}`", "Failed renaming {$adminTable} to {$usersTable}");
            self::log($logger, "Renamed {$adminTable} to {$usersTable}.");
            $hasUsers = true;
        }

        // 3. User table columns update
        if ($hasUsers) {
            self::repairUsersSchema($conn, $prefix, $logger);
        }

        // 4. Add id_owner column to dynamic_qrcodes
        $dynCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($dynTable) . "'");
        if ($dynCheck && $dynCheck->num_rows > 0) {
            $ownerCheck = $conn->query("SHOW COLUMNS FROM `{$dynTable}` LIKE 'id_owner'");
            if ($ownerCheck && $ownerCheck->num_rows === 0) {
                self::executeQuery($conn, "ALTER TABLE `{$dynTable}` ADD `id_owner` INT(25) NULL DEFAULT NULL AFTER `id`", "Failed adding id_owner to {$dynTable}");
                self::log($logger, "Added id_owner column to {$dynTable}.");
            }
            if ($ownerCheck) $ownerCheck->close();
        }
        if ($dynCheck) $dynCheck->close();

        // 5. Add id_owner column to static_qrcodes
        $statCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($statTable) . "'");
        if ($statCheck && $statCheck->num_rows > 0) {
            $ownerCheck = $conn->query("SHOW COLUMNS FROM `{$statTable}` LIKE 'id_owner'");
            if ($ownerCheck && $ownerCheck->num_rows === 0) {
                self::executeQuery($conn, "ALTER TABLE `{$statTable}` ADD `id_owner` INT(25) NULL DEFAULT NULL AFTER `id`", "Failed adding id_owner to {$statTable}");
                self::log($logger, "Added id_owner column to {$statTable}.");
            }
            if ($ownerCheck) $ownerCheck->close();
        }
        if ($statCheck) $statCheck->close();

        // 6. Create login_attempts table
        $laTable = $prefix . 'login_attempts';
        self::executeQuery($conn, "CREATE TABLE IF NOT EXISTS `{$laTable}` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `ip_address` varchar(45) NOT NULL,
          `username` varchar(50) NOT NULL,
          `attempted_at` datetime NOT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_ip_time` (`ip_address`, `attempted_at`),
          KEY `idx_user_time` (`username`, `attempted_at`),
          KEY `idx_user_ip_time` (`username`, `ip_address`, `attempted_at`),
          KEY `idx_attempted_at` (`attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", "Failed creating login_attempts table");

        // 7. Backfill id_owner for dynamic and static QR codes from creator records
        if ($hasUsers) {
            foreach ([$dynTable, $statTable] as $tName) {
                $tCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tName) . "'");
                if ($tCheck && $tCheck->num_rows > 0) {
                    $conn->query("UPDATE `{$tName}` t INNER JOIN `{$usersTable}` u ON t.`created_by` = u.`id` SET t.`id_owner` = t.`created_by` WHERE (t.`id_owner` IS NULL OR t.`id_owner` = 0) AND t.`created_by` > 0");

                    if ($operatorId !== null) {
                        $assignStmt = $conn->prepare("UPDATE `{$tName}` SET `id_owner` = ? WHERE `id_owner` IS NULL OR `id_owner` = 0");
                        if ($assignStmt) {
                            $assignStmt->bind_param('i', $operatorId);
                            $assignStmt->execute();
                            $assignStmt->close();
                        }
                    }

                    // Normalize any remaining non-positive IDs to NULL
                    $conn->query("UPDATE `{$tName}` SET `id_owner` = NULL WHERE `id_owner` <= 0");
                }
                if ($tCheck) $tCheck->close();
            }

            // 8. Safely add foreign key constraints if not present
            $fkDyn = 'fk_' . ($prefix !== '' ? $prefix : '') . 'dynamic_owner';
            $fkDynCheck = $conn->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = '{$fkDyn}' LIMIT 1");
            if ($fkDynCheck && $fkDynCheck->num_rows === 0) {
                $dynExists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($dynTable) . "'");
                if ($dynExists && $dynExists->num_rows > 0) {
                    $conn->query("UPDATE `{$dynTable}` SET `id_owner` = NULL WHERE `id_owner` IS NOT NULL AND `id_owner` NOT IN (SELECT `id` FROM `{$usersTable}`)");
                    @$conn->query("ALTER TABLE `{$dynTable}` ADD KEY `id_owner` (`id_owner`), ADD CONSTRAINT `{$fkDyn}` FOREIGN KEY (`id_owner`) REFERENCES `{$usersTable}` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
                }
                if ($dynExists) $dynExists->close();
            }
            if ($fkDynCheck) $fkDynCheck->close();

            $fkStat = 'fk_' . ($prefix !== '' ? $prefix : '') . 'static_owner';
            $fkStatCheck = $conn->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = '{$fkStat}' LIMIT 1");
            if ($fkStatCheck && $fkStatCheck->num_rows === 0) {
                $statExists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($statTable) . "'");
                if ($statExists && $statExists->num_rows > 0) {
                    $conn->query("UPDATE `{$statTable}` SET `id_owner` = NULL WHERE `id_owner` IS NOT NULL AND `id_owner` NOT IN (SELECT `id` FROM `{$usersTable}`)");
                    @$conn->query("ALTER TABLE `{$statTable}` ADD KEY `id_owner` (`id_owner`), ADD CONSTRAINT `{$fkStat}` FOREIGN KEY (`id_owner`) REFERENCES `{$usersTable}` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
                }
                if ($statExists) $statExists->close();
            }
            if ($fkStatCheck) $fkStatCheck->close();
        }

        // 9. Normalize legacy static_qrcodes content representation
        $sCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($statTable) . "'");
        if ($sCheck && $sCheck->num_rows > 0) {
            $legacyRows = $conn->query("SELECT `id`, `content` FROM `{$statTable}` WHERE `content` LIKE '%&lt;strong&gt;%' OR `content` LIKE '%&lt;div%' OR `content` LIKE '%&lt;b&gt;%'");
            if ($legacyRows && $legacyRows->num_rows > 0) {
                $upStmt = $conn->prepare("UPDATE `{$statTable}` SET `content` = ? WHERE `id` = ?");
                if ($upStmt) {
                    while ($r = $legacyRows->fetch_assoc()) {
                        $decoded = htmlspecialchars_decode($r['content'], ENT_QUOTES);
                        $upStmt->bind_param('si', $decoded, $r['id']);
                        $upStmt->execute();
                    }
                    $upStmt->close();
                }
            }
            if ($legacyRows) $legacyRows->close();
        }
        if ($sCheck) $sCheck->close();
    }

    /**
     * Migration 2.0.1: Dynamic QR identifier collation, collision audit, narrowing to VARCHAR(32) NOT NULL, unique index.
     */
    public static function migration201(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
        $dynTable = $prefix . 'dynamic_qrcodes';
        $dynTableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($dynTable) . "'");
        if ($dynTableCheck && $dynTableCheck->num_rows > 0) {
            $idColCheck = $conn->query("SHOW COLUMNS FROM `{$dynTable}` LIKE 'identifier'");
            if ($idColCheck && $idColCheck->num_rows > 0) {
                $colRow = $idColCheck->fetch_assoc();
                $isVarchar32 = (strtolower(trim($colRow['Type'] ?? '')) === 'varchar(32)');
                $isNotNull = (strtoupper(trim($colRow['Null'] ?? '')) === 'NO');
                $needsColumnModify = (!$isVarchar32 || !$isNotNull);

                $idxCheck = $conn->query("SHOW INDEX FROM `{$dynTable}` WHERE Key_name = 'idx_identifier'");
                $hasIndex = ($idxCheck && $idxCheck->num_rows > 0);
                if ($idxCheck) {
                    $idxCheck->close();
                }

                if (!$hasIndex || $needsColumnModify) {
                    $rowsRes = $conn->query("SELECT `id`, `identifier` FROM `{$dynTable}` ORDER BY `id` ASC");
                    $usedIdentifiers = [];
                    $recordsToFix = [];

                    if ($rowsRes) {
                        while ($row = $rowsRes->fetch_assoc()) {
                            $rawId = $row['identifier'];
                            $isValid = ($rawId !== null && $rawId !== '' && strlen($rawId) <= 32);
                            $normRawId = ($rawId !== null) ? strtolower(rtrim((string)$rawId)) : '';

                            if ($isValid && $normRawId !== '' && !isset($usedIdentifiers[$normRawId])) {
                                $usedIdentifiers[$normRawId] = true;
                            } else {
                                $recordsToFix[] = $row;
                            }
                        }
                        $rowsRes->close();
                    }

                    if (!empty($recordsToFix)) {
                        $upStmt = $conn->prepare("UPDATE `{$dynTable}` SET `identifier` = ? WHERE `id` = ?");
                        if ($upStmt) {
                            foreach ($recordsToFix as $rec) {
                                $origId = $rec['identifier'];
                                $recId = (int)$rec['id'];
                                $newId = null;
                                $normNewId = null;

                                if ($origId !== null && $origId !== '' && strlen($origId) > 32) {
                                    $candidate = substr($origId, 0, 32);
                                    $normCandidate = strtolower(rtrim($candidate));
                                    if ($normCandidate !== '' && !isset($usedIdentifiers[$normCandidate])) {
                                        $newId = $candidate;
                                        $normNewId = $normCandidate;
                                    }
                                }

                                while ($newId === null || isset($usedIdentifiers[$normNewId])) {
                                    $newId = bin2hex(random_bytes(8));
                                    $normNewId = strtolower(rtrim($newId));
                                }

                                $usedIdentifiers[$normNewId] = true;
                                $upStmt->bind_param('si', $newId, $recId);
                                $upStmt->execute();
                            }
                            $upStmt->close();
                            self::log($logger, "Resolved " . count($recordsToFix) . " identifier collisions/invalids in {$dynTable}.");
                        }
                    }

                    if ($needsColumnModify) {
                        self::executeQuery($conn, "ALTER TABLE `{$dynTable}` MODIFY `identifier` VARCHAR(32) NOT NULL", "Failed modifying identifier column to VARCHAR(32) NOT NULL");
                        self::log($logger, "Modified identifier column in {$dynTable} to VARCHAR(32) NOT NULL.");
                    }
                }

                if (!$hasIndex) {
                    self::executeQuery($conn, "ALTER TABLE `{$dynTable}` ADD UNIQUE KEY `idx_identifier` (`identifier`)", "Failed adding idx_identifier index to {$dynTable}");
                    self::log($logger, "Added unique index idx_identifier to {$dynTable}.");
                }
            }
            if ($idColCheck) {
                $idColCheck->close();
            }
        }
        if ($dynTableCheck) $dynTableCheck->close();
    }

    /**
     * Migration 2.0.2: Add covering date and owner/date indexes for dashboard aggregation queries.
     */
    public static function migration202(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
        $dynTable = $prefix . 'dynamic_qrcodes';
        $statTable = $prefix . 'static_qrcodes';

        $indexSpecs = [
            $dynTable => [
                'idx_created_at_scan' => '(`created_at`, `scan`)',
                'idx_owner_created_at_scan' => '(`id_owner`, `created_at`, `scan`)',
            ],
            $statTable => [
                'idx_created_at' => '(`created_at`)',
                'idx_owner_created_at' => '(`id_owner`, `created_at`)',
            ],
        ];

        foreach ($indexSpecs as $tableName => $indexes) {
            $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
            $tableExists = ($tableCheck && $tableCheck->num_rows > 0);
            if ($tableCheck) {
                $tableCheck->close();
            }

            if (!$tableExists) {
                continue;
            }

            foreach ($indexes as $indexName => $columnsSql) {
                $idxCheck = $conn->query("SHOW INDEX FROM `{$tableName}` WHERE Key_name = '" . $conn->real_escape_string($indexName) . "'");
                $hasIndex = ($idxCheck && $idxCheck->num_rows > 0);
                if ($idxCheck) {
                    $idxCheck->close();
                }

                if (!$hasIndex) {
                    self::executeQuery(
                        $conn,
                        "ALTER TABLE `{$tableName}` ADD KEY `{$indexName}` {$columnsSql}",
                        "Failed adding {$indexName} index to {$tableName}"
                    );
                    self::log($logger, "Added index {$indexName} to {$tableName}.");
                }
            }
        }
    }

    /**
     * Migration 2.0.3: Add missing auth and cleanup secondary indexes on users and login_attempts.
     */
    public static function migration203(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
        $usersTable = $prefix . 'users';
        $loginAttemptsTable = $prefix . 'login_attempts';

        $indexSpecs = [
            $usersTable => [
                'idx_series_id' => '(`series_id`)',
                'idx_type' => '(`type`)',
            ],
            $loginAttemptsTable => [
                'idx_attempted_at' => '(`attempted_at`)',
            ],
        ];

        self::ensureIndexes($conn, $indexSpecs, $logger);
    }

    /**
     * Migration 2.0.4: Add sort indexes for deferred-join listing pagination on
     * dynamic_qrcodes, static_qrcodes, and users.
     */
    public static function migration204(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
        $dynTable = $prefix . 'dynamic_qrcodes';
        $statTable = $prefix . 'static_qrcodes';
        $usersTable = $prefix . 'users';

        $indexSpecs = [
            $dynTable => [
                'idx_filename' => '(`filename`)',
                'idx_updated_at' => '(`updated_at`)',
                'idx_owner_filename' => '(`id_owner`, `filename`)',
                'idx_owner_updated_at' => '(`id_owner`, `updated_at`)',
            ],
            $statTable => [
                'idx_filename' => '(`filename`)',
                'idx_type' => '(`type`)',
                'idx_updated_at' => '(`updated_at`)',
                'idx_owner_filename' => '(`id_owner`, `filename`)',
                'idx_owner_type' => '(`id_owner`, `type`)',
                'idx_owner_updated_at' => '(`id_owner`, `updated_at`)',
            ],
            $usersTable => [
                'idx_type' => '(`type`)',
            ],
        ];

        self::ensureIndexes($conn, $indexSpecs, $logger);
    }

    /**
     * Ensure each table in $indexSpecs exists and has every listed secondary index.
     */
    private static function ensureIndexes(\mysqli $conn, array $indexSpecs, ?callable $logger): void {
        foreach ($indexSpecs as $tableName => $indexes) {
            $escapedTable = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tableName);
            $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($escapedTable) . "'");
            $tableExists = ($tableCheck && $tableCheck->num_rows > 0);
            if ($tableCheck) {
                $tableCheck->close();
            }

            if (!$tableExists) {
                continue;
            }

            foreach ($indexes as $indexName => $columnsSql) {
                $idxCheck = $conn->query("SHOW INDEX FROM `{$tableName}` WHERE Key_name = '" . $conn->real_escape_string($indexName) . "'");
                $hasIndex = ($idxCheck && $idxCheck->num_rows > 0);
                if ($idxCheck) {
                    $idxCheck->close();
                }

                if (!$hasIndex) {
                    self::executeQuery(
                        $conn,
                        "ALTER TABLE `{$tableName}` ADD KEY `{$indexName}` {$columnsSql}",
                        "Failed adding {$indexName} index to {$tableName}"
                    );
                    self::log($logger, "Added index {$indexName} to {$tableName}.");
                }
            }
        }
    }

    /**
     * Helper to execute query with detailed exception on failure.
     */
    private static function executeQuery(\mysqli $conn, string $sql, string $errorMessage): void {
        if ($conn->query($sql) === false) {
            throw new \RuntimeException($errorMessage . ': ' . $conn->error);
        }
    }

    /**
     * Helper to log messages.
     */
    private static function log(?callable $logger, string $message): void {
        if ($logger !== null) {
            $logger($message);
        }
    }
}
