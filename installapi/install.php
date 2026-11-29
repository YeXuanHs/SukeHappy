<?php
session_start();
header("Content-Type:application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
http_response_code(200);

function out_json($data)
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function curl_get($url)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $result = curl_exec($ch);
    if ($result === false) {
        error_log("[installapi] curl 失败: " . curl_error($ch) . " url=" . $url);
    } else {
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode >= 400) {
            error_log("[installapi] curl HTTP " . $httpCode . " url=" . $url);
        }
    }
    curl_close($ch);
    return $result;
}

function formatSize($size)
{
    $index = 0;
    $unit = ["B", "KB", "MB", "GB", "TB", "PB"];
    while ($size >= 1024 && $index < 5) {
        $size /= 1024;
        $index++;
    }
    return round($size, 2) . " " . $unit[$index];
}

function get_remote_file_size($url)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    curl_close($ch);
    return $size ?: -1;
}

function save_tmp_path($tmpPath, $tmpSize)
{
    $file = __DIR__ . "/tmp_path.txt";
    try {
        
        if (!file_exists($tmpPath)) {
            @touch($tmpPath);
        }
        file_put_contents($file, json_encode([
            "tmp_path" => $tmpPath,
            "tmp_size" => $tmpSize
        ]));
    } catch (Exception $e) {
        out_json(["code" => 201, "msg" => "安装错误代码2008，请联系管理员！"]);
    }
}

function get_tmp_path()
{
    $file = __DIR__ . "/tmp_path.txt";
    if (!file_exists($file)) {
        out_json(["code" => 201, "msg" => "安装错误代码2009，请联系管理员！"]);
    }
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function deleteDirectory($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === "." || $item === "..") {
            continue;
        }
        $path = $dir . "/" . $item;
        if (is_dir($path)) {
            deleteDirectory($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function is_install()
{
    if (file_exists(__DIR__ . "/../install.lock")) {
        out_json([
            "code" => 201,
            "msg" => "您已经安装过了，如需重新安装，请删除/public目录下的install.lock文件！"
        ]);
    }
}

function connectDatabase($config)
{
    $dsn = "mysql:host=" . $config["hostname"]
        . ";port=" . ($config["hostport"] ?? "3306")
        . ";charset=" . ($config["charset"] ?? "utf8mb4");
    $pdo = new PDO($dsn, $config["username"], $config["password"]);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("USE `" . $config["database"] . "`");
    return $pdo;
}

function try_connect_database($webPath)
{
    $file = $webPath . "/../app/config/database.php";
    if (!file_exists($file)) {
        return null;
    }
    $config = require $file;
    if (!isset($config["hostname"], $config["database"], $config["username"], $config["password"])) {
        return null;
    }
    try {
        return connectDatabase($config);
    } catch (Throwable $e) {
        return null;
    }
}

function resolve_admin_base($webPath, $adminUrl = "")
{
    $candidates = [dirname(__DIR__), $webPath, dirname($webPath)];

    $rel = ltrim((string) $adminUrl, "/");
    if ($rel !== "") {
                foreach ($candidates as $cand) {
            if (is_dir($cand . "/" . $rel)) {
                return rtrim((string) realpath($cand), "/");
            }
        }
    }

        foreach ($candidates as $cand) {
        if (is_dir($cand . "/admin_path")) {
            return rtrim((string) realpath($cand), "/");
        }
    }

        foreach ($candidates as $cand) {
        if (is_dir($cand)) {
            return rtrim((string) realpath($cand), "/");
        }
    }

    return rtrim((string) $webPath, "/");
}

function importFile($pdo, $files)
{
    $result = [];
    try {
        foreach ($files as $file) {
            $sql = file_get_contents($file);
            $statements = [];
            $buffer = "";
            $tables = [];
            foreach (explode("\n", $sql) as $line) {
                if (preg_match("/CREATE TABLE (IF NOT EXISTS )?`?(\w+)`?/i", $line, $match)) {
                    $tables[$match[2]] = "待验证";
                }
                $trim = trim($line);
                if ($trim === "" || substr($trim, 0, 2) === "--") {
                    continue;
                }
                if (substr($trim, 0, 3) === "/*!" && substr($trim, -2) === "*/") {
                    continue;
                }
                $buffer .= $line;
                if (substr($trim, -1) === ";") {
                    $statements[] = trim($buffer);
                    $buffer = "";
                }
            }
            try {
                $pdo->beginTransaction();
                foreach ($statements as $statement) {
                    $pdo->exec($statement);
                }
                $pdo->commit();
                foreach ($tables as $table => $status) {
                    
                    $pattern = str_replace(["\\", "_", "%"], ["\\\\", "\\_", "\\%"], $table);
                    $query = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($pattern));
                    $tables[$table] = $query->rowCount() > 0 ? "导入成功" : "导入失败";
                }
                $result[] = ["file" => basename($file), "tables" => $tables];
            } catch (PDOException $e) {
                $pdo->rollBack();
                $result[] = [
                    "file" => basename($file),
                    "msg" => "数据库导入失败: " . $e->getMessage(),
                    "tables" => $tables
                ];
            }
        }
        
        $failed = [];
        foreach ($result as $item) {
            foreach (($item["tables"] ?? []) as $table => $status) {
                if ($status !== "导入成功") {
                    $failed[] = $table;
                }
            }
        }
        $code = empty($failed) ? 200 : 201;
        return json_encode([
            "code" => $code,
            "data" => $result,
            "msg" => empty($failed) ? "所有表导入成功" : "部分表导入失败"
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        return json_encode(["code" => 201, "msg" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

function deleteInstallFile($downloadCache, $webPath, $pathwwwmb, $pdo)
{
    try {
        
        $cacheDir = $downloadCache;
        if (is_dir($cacheDir)) {
            deleteDirectory($cacheDir);
        }
        foreach ($pathwwwmb as $path) {
            $dir = $webPath . "/" . ltrim($path, "/");
            if (is_dir($dir)) {
                deleteDirectory($dir);
            }
        }
        
        foreach ([
            dirname($webPath) . "/app/home/controller/ViewController.php",
            $webPath . "/app/home/controller/ViewController.php",
        ] as $viewController) {
            if (file_exists($viewController . ".bak")) {
                rename($viewController . ".bak", $viewController);
                break;
            }
        }
        if ($pdo instanceof PDO) {
            try {
                $pdo->beginTransaction();
                
                $tables = $pdo->query("SHOW TABLES LIKE 'shd\\_tpl\\_%'")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($tables as $table) {
                    $pdo->exec("DROP TABLE IF EXISTS `" . $table . "`");
                }
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
            }
        }
        $adminurlmb = __DIR__ . "/adminurlmb.txt";
        $adminUrl = "";
        if (file_exists($adminurlmb)) {
            $adminUrl = trim(file_get_contents($adminurlmb));
        }

        $adminBase = resolve_admin_base($webPath, $adminUrl);

        if ($adminUrl !== "") {
            $adminDir = $adminBase . "/" . ltrim($adminUrl, "/");
            if (is_dir($adminDir)) {
                deleteDirectory($adminDir);
            }
        }
        if (is_dir($adminBase . "/admin_path")) {
            deleteDirectory($adminBase . "/admin_path");
        }

        $base = dirname($webPath);
        $items = [
            "/data/route/template.php",
            "/app/template",
            "/app/home/controller/ViewController.forces.php",
        ];
        foreach ($items as $item) {
            $dir = $base . $item;
            if (is_dir($dir)) {
                deleteDirectory($dir);
            }
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

$domain = $_SERVER["HTTP_HOST"] ?? "未知";

$license_site = "www.sukeyun.com";
$web_path = $_SERVER["DOCUMENT_ROOT"] ?? "";
$thispdo = null;

$download_cache = __DIR__ . "/download_cache";
$versionpath = __DIR__ . "/version.txt";
$adminurlmbpath = __DIR__ . "/adminurlmb.txt";
$php_version = phpversion();

$pathwwwmb = [
    "www" => "/themes/web/www",
    "userCenter" => "/themes/clientarea/userCenter",
    "server" => "/themes/cart/server"
];
$path = $pathwwwmb;

is_install();

if (!$thispdo instanceof PDO) {
    $thispdo = try_connect_database($web_path);
}

if (isset($_GET["step"]) && $_GET["step"] === "editFolder" && isset($_GET["path"])) {
    $key = $_GET["path"];
    if (empty($key)) {
        out_json(["code" => 201, "msg" => "需修改的文件夹名不能为空！"]);
    }
    if (!isset($path[$key])) {
        out_json(["code" => 201, "msg" => "需修改的文件夹名错误！"]);
    }
    $src = $web_path . "/" . ltrim($path[$key], "/");
    if (!file_exists($src)) {
        out_json(["code" => 201, "msg" => "需修改的文件夹路径 " . $src . " 不存在！"]);
    }
    $dst = $src . "bak";
    if (!rename($src, $dst)) {
        out_json(["code" => 201, "msg" => "修改 " . $key . " 文件夹名称失败"]);
    }
    out_json([
        "code" => 200,
        "msg" => "已成功将文件夹名 " . $key . " 修改为 " . $key . "bak！"
    ]);
}

if (isset($_GET["step"])) {
    $step = (string)$_GET["step"];

    if ($step === "1") {
        
        if (!is_dir(dirname($web_path) . "/app")) {
            error_log(sprintf(
                "[installapi] 路径自检异常 DOCUMENT_ROOT=%s realpath(..)=%s 期望存在 %s/app",
                $web_path,
                realpath($web_path . "/.."),
                dirname($web_path)
            ));
        }

        foreach ([
            $web_path . "/admin_path",
            $web_path . "/public/admin_path",
            dirname($web_path) . "/admin_path",
        ] as $staleAdmin) {
            if (is_dir($staleAdmin)) {
                deleteDirectory($staleAdmin);
            }
        }
        
        foreach ($pathwwwmb as $key => $rel) {
            $occupied = $web_path . "/" . ltrim($rel, "/");
            if (file_exists($occupied)) {
                out_json([
                    "code" => 2099,
                    "path" => (string) $key,
                    "msg" => "模板安装所需文件夹已被其他模板占用！，目录路径" . $web_path . $rel . "，请修改文件夹名或删除文件夹再进行安装！"
                ]);
            }
        }

        $extend = extension_loaded("swoole_loader") ? "success" : "danger";
        $os = PHP_OS;
        $server = $_SERVER["SERVER_SOFTWARE"] ?? "未知";
        $projectPath = dirname($web_path);
        $pathStatus = is_writable($projectPath) ? "success" : "danger";
        $licenseUrl = "https://encryption.345idc.com/ky/query/website?site=" . $license_site;
        $licenseData = curl_get($licenseUrl);
        if (!$licenseData) {
            out_json([
                "code" => 201,
                "msg" => "授权服务器连接失败,请检查网络连接或联系管理员,错误代码(1)！"
            ]);
        }
        $licenseData = json_decode($licenseData, true);
        $version = "1.0.0";
        $banner = [];
        $installingExtensions = [];
        if (isset($licenseData["data"])) {
            $installingExtensions = $licenseData["data"]["installingExtensions"] ?? [];
            $version = $licenseData["data"]["version"] ?? "1.0.0";
            $banner = $licenseData["data"]["banner"] ?? [];
        }
        $dbVersion = "未知";
        if ($thispdo instanceof PDO) {
            try {
                $dbVersion = $thispdo->query("SELECT VERSION()")->fetchColumn() ?: "未知";
            } catch (Throwable $e) {
                $dbVersion = "未知";
            }
        }
        $response = [
            "code" => 200,
            "php_version" => $php_version ?: "未知",
            "os" => $os ?: "未知",
            "server" => $server ?: "未知",
            "extend" => $extend ?: "未知",
            "domain" => $domain,
            "db_version" => $dbVersion,
            "version" => $version,
            "banner" => $banner,
            "path_status" => $pathStatus,
            "installingExtensions" => $installingExtensions,
            "safeThreads" => defined("PHP_ZTS") && PHP_ZTS ? "线程安全（ZTS）" : "非线程安全（NTS）"
        ];
        file_put_contents($versionpath, $version);
        out_json($response);
    }

    if ($step === "2") {
        if (!isset($_GET["adminurl"]) || empty($_GET["adminurl"])) {
            out_json(["code" => 201, "msg" => "模板后台目录不能为空！"]);
        }
        $adminurl = trim($_GET["adminurl"]);
        file_put_contents($adminurlmbpath, $adminurl);

        foreach ([
            dirname(__DIR__) . "/" . ltrim($adminurl, "/"),
            $web_path . "/" . ltrim($adminurl, "/"),
            dirname($web_path) . "/" . ltrim($adminurl, "/"),
        ] as $adminDir) {
            if (is_dir($adminDir)) {
                out_json(["code" => 201, "msg" => "后台目录已存在，请重新定义模板后台路径！"]);
            }
        }
        if (!$thispdo instanceof PDO) {
            $thispdo = try_connect_database($web_path);
        }
        if ($thispdo instanceof PDO) {
            try {
                $stmt = $thispdo->prepare(
                    "UPDATE `shd_tpl_config` SET `value` = :adminpath WHERE `label` = 'adminpath'"
                );
                $stmt->bindValue(":adminpath", $adminurl);
                $stmt->execute();
            } catch (PDOException $e) {
                
                error_log("[installapi] step=2 提前写 adminpath 失败(已忽略): " . $e->getMessage());
            }
        }
        out_json(["code" => 200, "msg" => "验证通过！"]);
    }

    if ($step === "3") {
        if (!isset($_GET["adminurl"]) || empty($_GET["adminurl"])) {
            out_json(["code" => 201, "msg" => "模板后台目录路径不能为空！"]);
        }
        $license = "https://encryption.345idc.com/ky/query/DownloadAddress?site="
            . $license_site
            . "&adminurl=" . urlencode($_GET["adminurl"])
            . "&phpversion=" . urlencode($php_version);
        $licenseData = curl_get($license);
        if (!$licenseData) {
            out_json([
                "code" => 201,
                "msg" => "授权服务器连接失败,请检查网络连接或联系管理员检查授权服务器,错误代码(2)"
            ]);
        }
        $licenseData = json_decode($licenseData, true);
        if (isset($licenseData["code"]) && $licenseData["code"] != 200) {
            out_json(["code" => 201, "msg" => $licenseData["message"] ?? "授权失败"]);
        }
        $downloadUrl = $licenseData["data"]["download_url"] ?? "";
        $adminurl = $licenseData["data"]["adminurl"] ?? "";
        $identification = $licenseData["data"]["identification"] ?? "";
        $downloadSize = get_remote_file_size($downloadUrl);
        if ($downloadSize <= 1) {
            out_json(["code" => 201, "msg" => "错误：下载地址连接失败,安装包下载失败！"]);
        }
        try {
            file_put_contents(__DIR__ . "/download.txt", json_encode([
                "download_url" => $downloadUrl,
                "adminurl" => $adminurl,
                "id" => $identification
            ]));
        } catch (Exception $e) {
            out_json(["code" => 201, "msg" => "安装错误代码2007，请联系管理员！"]);
        }
        out_json([
            "code" => 200,
            "msg" => "success",
            "size" => formatSize($downloadSize)
        ]);
    }

    if ($step === "4") {
        if (!isset($_GET["action"]) || empty($_GET["action"])) {
            out_json(["code" => 201, "msg" => "未知的操作。"]);
        }
        $downloadFile = __DIR__ . "/download.txt";
        if (!file_exists($downloadFile)) {
            out_json(["code" => 201, "msg" => "下载信息不存在，请先执行下载地址获取步骤。"]);
        }
        $downloadData = json_decode(file_get_contents($downloadFile), true);
        $remoteUrl = $downloadData["download_url"] ?? "";
        $action = (string)$_GET["action"];
        if ($action === "1") {
            if (!is_dir($download_cache)) {
                if (!@mkdir($download_cache, 0777, true)) {
                    out_json(["code" => 201, "msg" => "创建下载缓存文件夹失败，请检查目录权限。"]);
                }
            }
            $fileSize = get_remote_file_size($remoteUrl);
            $tmpPath = $download_cache . "/update_" . time() . ".zip";
            save_tmp_path($tmpPath, $fileSize);
            echo json_encode(["code" => 200, "msg" => "开始下载"]);
            if (function_exists("fastcgi_finish_request")) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);
            set_time_limit(0);
            $ctx = stream_context_create([
                "ssl" => ["verify_peer" => false, "verify_peer_name" => false]
            ]);
            $fp = @fopen($remoteUrl, "rb", false, $ctx);
            $out = @fopen($tmpPath, "wb");
            if (!$fp || !$out) {
                if (is_resource($fp)) {
                    fclose($fp);
                }
                if (is_resource($out)) {
                    fclose($out);
                }
                @unlink($tmpPath);
                exit;
            }
            $emptyReads = 0;
            while (!feof($fp)) {
                
                if (!file_exists($tmpPath)) {
                    fclose($out);
                    fclose($fp);
                    error_log("[installapi] 下载中断: 临时文件被删除 " . $tmpPath);
                    exit;
                }
                $chunk = fread($fp, 1024 * 8);
                if ($chunk === false) {
                    fclose($out);
                    fclose($fp);
                    @unlink($tmpPath);
                    error_log("[installapi] 下载中断: 读取失败 " . $remoteUrl);
                    exit;
                }
                if ($chunk === "") {
                    
                    if (feof($fp)) {
                        break;
                    }
                    if (++$emptyReads > 200) {
                        fclose($out);
                        fclose($fp);
                        @unlink($tmpPath);
                        error_log("[installapi] 下载中断: 连续空读超限 " . $remoteUrl);
                        exit;
                    }
                    usleep(10000);
                    continue;
                }
                $emptyReads = 0;
                if (fwrite($out, $chunk) === false) {
                    fclose($out);
                    fclose($fp);
                    @unlink($tmpPath);
                    error_log("[installapi] 下载中断: 写入失败(磁盘空间/权限) " . $tmpPath);
                    exit;
                }
            }
            fclose($fp);
            fclose($out);
            exit;
        }
        if ($action === "2") {
            $tmp = get_tmp_path();
            $tmpPath = $tmp["tmp_path"] ?? "";
            $tmpSize = (int)($tmp["tmp_size"] ?? 0);
            if (!$tmpPath || !file_exists($tmpPath)) {
                out_json(["code" => 201, "msg" => "临时文件不存在，请重试。"]);
            }
            $fileSize = filesize($tmpPath);
            $percent = $tmpSize > 0 ? number_format(round($fileSize / $tmpSize, 2) * 100, 2) : "0.00";
            $downloaded = formatSize($fileSize);
            $total = formatSize($tmpSize);
            out_json([
                "code" => 200,
                "data" => [
                    "percent" => $percent,
                    "size" => $total,
                    "downloaded" => $downloaded . "/" . $total
                ]
            ]);
        }
        out_json(["code" => 201, "msg" => "未知的操作。"]);
    }

    if ($step === "5") {
        $tmp = get_tmp_path();
        $tmpPath = $tmp["tmp_path"] ?? "";
        if (!$tmpPath || !file_exists($tmpPath)) {
            deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
            out_json(["code" => 201, "msg" => "临时文件不存在，请重试。"]);
        }

        $downloadFile = __DIR__ . "/download.txt";
        if (!file_exists($downloadFile)) {
            deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
            out_json(["code" => 201, "msg" => "下载信息不存在，请重新获取安装包。"]);
        }
        $downloadData = json_decode(file_get_contents($downloadFile), true);
        $identification = $downloadData["id"] ?? "";
        $adminpath = $downloadData["adminurl"] ?? "";

        foreach ($pathwwwmb as $key => $rel) {
            $occupied = $web_path . "/" . ltrim($rel, "/");
            if (file_exists($occupied)) {
                out_json([
                    "code" => 201,
                    "msg" => "模板安装所需文件夹已被其他模板占用！目录路径 " . $occupied
                        . "，请先将其改名（如加 bak 后缀）或删除，然后重新从第一步开始安装。"
                ]);
            }
        }

        if (!extension_loaded("zip")) {
            out_json([
                "code" => 201,
                "msg" => "缺少 zip 扩展，会造成无法安装，请先安装 zip 扩展。"
            ]);
        }
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
            out_json(["code" => 201, "msg" => "解压失败"]);
        }
        $zip->extractTo($web_path . "/../");
        $zip->close();

        $adminBase = resolve_admin_base($web_path, $adminpath);

        if (!is_dir($adminBase . "/admin_path")) {
            error_log(sprintf(
                "[installapi] admin_path 未找到 web_path=%s __DIR__=%s extractTo=%s candidates=%s/%s",
                $web_path,
                __DIR__,
                realpath($web_path . "/.."),
                $adminBase,
                $adminBase . "/admin_path"
            ));
            deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
            out_json(["code" => 201, "msg" => "后台目录不存在"]);
        }

        $admin = $adminBase . "/admin_path";
        $adminurl = $adminBase . "/" . ltrim($adminpath, "/");

        if (!rename($admin, $adminurl)) {
            deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
            out_json(["code" => 201, "msg" => "重命名后台目录名称失败"]);
        }

        $versionFile = $web_path . "/../app/template/version.txt";

        if (file_exists($versionpath)) {
            @file_put_contents($versionFile, file_get_contents($versionpath));
        }
        $sqlDirectory = $web_path . "/../app/template/downloads";
        $sqlFiles = glob($sqlDirectory . "/*.sql") ?: [];
        if ($thispdo instanceof PDO) {
            $importResult = json_decode(importFile($thispdo, $sqlFiles), true);
            if (!isset($importResult["code"]) || $importResult["code"] != 200) {
                deleteInstallFile($download_cache, $web_path, $pathwwwmb, $thispdo);
                out_json([
                    "code" => 201,
                    "msg" => implode(",", $importResult["msg"] ?? [])
                ]);
            }
        }
        if ($thispdo instanceof PDO) {
            try {
                $stmt = $thispdo->prepare(
                    "UPDATE `shd_tpl_config` SET `value` = :adminpath WHERE `label` = 'adminpath'"
                );
                $stmt->bindValue(":adminpath", $adminpath);
                $stmt->execute();
            } catch (PDOException $e) {
                out_json(["code" => 201, "msg" => "更新后台地址失败: " . $e->getMessage()]);
            }
        }
        if (is_dir($sqlDirectory)) {
            foreach (glob($sqlDirectory . "/*.sql") ?: [] as $sqlFile) {
                @unlink($sqlFile);
            }
            foreach (glob($sqlDirectory . "/*", GLOB_ONLYDIR) ?: [] as $dir) {
                @rmdir($dir);
            }
            @rmdir($sqlDirectory);
        }

        echo json_encode([
            "code" => 200,
            "msg" => "success",
            "percent" => "100",
            "adminurl" => "http://" . $domain . "/" . ltrim($adminpath, "/")
        ], JSON_UNESCAPED_UNICODE);
        if (function_exists("fastcgi_finish_request")) {
            fastcgi_finish_request();
        }
        @flush();

        $lockFile = __DIR__ . "/../install.lock";
        if (!file_exists($lockFile)) {
            $fp = fopen($lockFile, "w");
            fwrite($fp, "安装成功,安装日期" . date("Y-m-d H:i:s"));
            fclose($fp);
        }

        $installDir = __DIR__;
        if (is_dir($installDir)) {
            deleteDirectory($installDir);
        }
        exit;
    }
}

out_json(["code" => 201, "msg" => "未知的操作。"]);
