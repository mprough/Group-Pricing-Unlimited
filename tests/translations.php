<?php
if (PHP_SAPI !== 'cli' || ini_get('zend.assertions') != 1) {
    exit(1);
}
define('IS_ADMIN_FLAG', true);
$source = dirname(__DIR__) . '/zc_plugins/GroupPricingUnlimited/v2.0.9';
$root = sys_get_temp_dir() . '/gpu-' . bin2hex(random_bytes(8));
$shared = $root . '/languages';
$version = $root . '/v2.0.9';
$classes = $version . '/catalog/includes/classes';
mkdir($shared, 0700, true);
mkdir($version . '/languages', 0700, true);
mkdir($classes, 0700, true);
try {
    copy($source . '/languages/english.php', $version . '/languages/english.php');
    foreach (['GpuConfig.php','GpuLanguage.php','GroupPricingUnlimited.php'] as $file) {
        copy($source . '/catalog/includes/classes/' . $file, $classes . '/' . $file);
    }
    require $classes . '/GpuLanguage.php';
    $english = GpuLanguage::text('description');
    assert($english !== '');
    file_put_contents($shared . '/french.php', "<?php return ['title'=>'Prix & tarif','description'=>' ', 'unknown'=>'bad', 'title_STATUS'=>'Mode FR'];");
    $_SESSION['language'] = 'french';
    assert(GpuLanguage::text('title') === 'Prix &amp; tarif');
    assert(GpuLanguage::text('description') === $english);
    file_put_contents($shared . "/quotes.php", "<?php return " . var_export(["title"=>"Remise d'équipe <b> & test"], true) . ";");
    $_SESSION['language'] = 'quotes';
    $title = GpuLanguage::text('title');
    assert(strip_tags($title) === "Remise d'équipe &lt;b&gt; &amp; test");
    $_SESSION['language'] = 'french';
    GpuLanguage::adminLabels();
    assert(CFGTITLE_MODULE_ORDER_TOTAL_GPU_STATUS === 'Mode FR');
    foreach (['invalid'=>'return [', 'scalar'=>'return 1;', 'badtype'=>"return ['description'=>[]];"] as $language=>$script) {
        file_put_contents("$shared/$language.php", '<?php ' . $script);
        $_SESSION['language'] = $language;
        assert(GpuLanguage::text('description') === $english);
    }
    echo "Translation fallback passed\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
