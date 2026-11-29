<?php


$web_path = $_SERVER["DOCUMENT_ROOT"] ?? "";
if ($web_path === "") {
    die("无法获取 DOCUMENT_ROOT，请在 Web 环境下运行本脚本");
}
$site_root = dirname($web_path);


function remove_path($path)
{
    try {
        if (is_file($path) || is_link($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            
            $method = ($item->isLink() || !$item->isDir()) ? "unlink" : "rmdir";
            @$method($item->getPathname());
        }
        @rmdir($path);
    } catch (Throwable $e) {
        echo "删除失败: " . $e->getMessage() . "<br>";
    }
}


function drop_tpl_tables($conn)
{
    $result = $conn->query("SHOW TABLES LIKE 'shd\\_tpl\\_%'");
    if (!$result) {
        echo "数据库查询失败: " . $conn->error . "<br>";
        return false;
    }
    $ok = true;
    while ($row = $result->fetch_array(MYSQLI_NUM)) {
        $table = $row[0];
        if (!$conn->query("DROP TABLE IF EXISTS `" . $table . "`")) {
            echo "删除数据表失败: " . $conn->error . "<br>";
            $ok = false;
            continue;
        }
        echo "已删除数据表：" . $table . "<br>";
    }
    return $ok;
}


$configFile = $web_path . "/../app/config/database.php";
if (!file_exists($configFile)) {
    echo "查找不到数据库配置文件";
    exit;
}

$config      = require $configFile;
$db_name     = $config["database"] ?? "";
$db_host     = $config["hostname"] ?? "";
$db_user     = $config["username"] ?? "";
$db_password = $config["password"] ?? "";



if (function_exists("mysqli_report")) {
    mysqli_report(MYSQLI_REPORT_OFF);
}
try {
    $conn = @new mysqli($db_host, $db_user, $db_password, $db_name);
    if ($conn->connect_error) {
        die("连接失败: " . $conn->connect_error);
    }
} catch (Throwable $e) {
    die("连接失败: " . $e->getMessage());
}
if (!$conn->select_db($db_name)) {
    die("选择数据库失败: " . $conn->error);
}


if (!isset($_GET["password"])) {
    echo <<<'HTML'
    <!DOCTYPE html>
    <html lang="zh">

    <head>
        <meta charset="UTF-8">
        <title>删除操作授权</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background-color: #f4f4f4;
                margin: 40px;
                color: #333;
            }

            form {
                background: #fff;
                padding: 20px;
                border-radius: 8px;
                box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
                max-width: 500px;
                margin: auto;
            }

            hr {
                border: none;
                height: 1px;
                background-color: #ddd;
                margin-top: 20px;
                margin-bottom: 20px;
            }

            label {
                font-size: 16px;
                display: block;
                margin-bottom: 10px;
            }

            input[type="text"] {
                width: calc(100% - 22px);
                padding: 10px;
                border: 1px solid #ccc;
                border-radius: 4px;
                box-sizing: border-box;
                display: block;
                margin-bottom: 20px;
            }

            button {
                background-color: #007BFF;
                color: white;
                padding: 10px 20px;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-size: 16px;
                transition: background-color 0.3s;
            }

            button:hover {
                background-color: #0056b3;
            }
        </style>
    </head>

    <body>
        <form action="" method="get">
            <hr>
            <label for="password">(防止被恶意卸载)请输入密码（<span style="color:red">密码为数据库名称</span>，请前往宝塔数据库查看你魔方财务正在使用的数据库名称）后开始卸载！</label>
            <hr>
            </br>
            <input type="text" id="password" name="password" required placeholder="请输入数据库名称">
            <button type="submit">提交</button>
        </form>
    </body>

    </html>


HTML;
    exit;
}

$inputPassword = is_string($_GET["password"]) ? $_GET["password"] : "";
if (!hash_equals((string) $db_name, $inputPassword)) {
    echo "密码错误！";
    exit;
}


$siteTargets = [
    $site_root . "/data/route/template.php",
    $site_root . "/app/template",
    $site_root . "/app/home/controller/ViewController.forces.php",
];
foreach ($siteTargets as $target) {
    remove_path($target);
}


foreach ([
    $site_root . "/admin_path",
    $web_path . "/admin_path",
    $site_root . "/public/admin_path",
] as $adminPathDir) {
    if (is_dir($adminPathDir)) {
        remove_path($adminPathDir);
    }
}


$themeTargets = [
    "/themes/web/www" => "/config/ApiController.php",
    "/themes/cart/server" => "/static/config.php",
    "/themes/clientarea/userCenter" => "/static/config.php",
];
foreach ($themeTargets as $rel => $marker) {
    if (file_exists($web_path . $rel . $marker)) {
        remove_path($web_path . $rel);
    }
}



$adminName = "";
foreach (["shd_tpl_config"] as $configTable) {
    $res = $conn->query("SELECT `value` FROM `{$configTable}` WHERE `label` = 'adminpath'");
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $adminName = trim((string) ($row["value"] ?? ""));
        break;
    }
}
if ($adminName === "") {
    error_log("[installapi:uninstall] 未读到 adminpath，后台目录将不会被删除");
}

if ($adminName !== "") {
    $adminName = ltrim($adminName, "/");
    $realWeb = realpath($web_path) ?: $web_path;
    $realRoot = realpath($site_root) ?: $site_root;

    
    $candidates = array_unique([
        $web_path . "/" . $adminName,
        $site_root . "/" . $adminName,
        $site_root . "/public/" . $adminName,
    ]);
    foreach ($candidates as $candidate) {
        $real = realpath($candidate);
        if ($real === false) {
            continue;
        }
        if ($real === $realWeb || $real === $realRoot) {
            error_log("[installapi:uninstall] 跳过疑似网站根目录: " . $candidate);
            continue;
        }
        remove_path($real);
    }
}


$home = $site_root . "/app/home/controller/ViewController.php";
$backup = $home . ".bak";
if (file_exists($home) && file_exists($backup)) {
    $content = file_get_contents($home);
    
    if (strpos($content, "dataFetch") !== false) {
        try {
            unlink($home);
            rename($backup, $home);
        } catch (Exception $e) {
            echo "重命名失败: " . $e->getMessage();
        }
    }
}


$tablesDropped = drop_tpl_tables($conn);
$conn->close();


foreach ([$web_path . "/install.lock", $site_root . "/public/install.lock"] as $lock) {
    if (file_exists($lock)) {
        @unlink($lock);
    }
}

if ($tablesDropped) {
    echo "卸载完成！<br>";
} else {
    echo "卸载完成，但部分数据表删除失败，请手动检查 shd_tpl_ 前缀的表。<br>";
}
