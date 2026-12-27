<?php
defined('IS_ADMIN_FLAG') || exit;
if (!class_exists('GroupPricingUnlimited', false)) {
    require_once __DIR__ . '/GroupPricingUnlimited.php';
}

final class GpuLanguage
{
    private static function labels(): array
    {
        static $cache = [];
        $language = $_SESSION['language'] ?? 'english';
        if (!is_string($language) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $language)) {
            $language = 'english';
        }
        if (isset($cache[$language])) {
            return $cache[$language];
        }
        $version = dirname(__DIR__, 3);
        $labels = require $version . '/languages/english.php';
        foreach (GroupPricingUnlimited::SETTINGS as $key => [$title, , , $description]) {
            $labels['title_' . $key] = $title;
            $labels['description_' . $key] = $description;
        }
        $file = dirname($version) . '/languages/' . $language . '.php';
        if (is_file($file) && is_readable($file)) {
            try {
                $overrides = (static fn($path) => require $path)($file);
            } catch (Throwable $e) {
                $overrides = [];
            }
            foreach (is_array($overrides) ? $overrides : [] as $key => $value) {
                if (isset($labels[$key]) && is_string($value) && trim($value) !== '') {
                    $labels[$key] = $value;
                }
            }
        }
        return $cache[$language] = $labels;
    }

    public static function text(string $key): string
    {
        // Order-total titles are also consumed as plain text by Zen Cart.
        $flags = $key === 'title' ? ENT_NOQUOTES : ENT_QUOTES;
        return htmlspecialchars(self::labels()[$key], $flags | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function adminLabels(): void
    {
        foreach (array_keys(GroupPricingUnlimited::SETTINGS) as $key) {
            foreach (['CFGTITLE_' => 'title_', 'CFGDESC_' => 'description_'] as $prefix => $field) {
                $name = $prefix . 'MODULE_ORDER_TOTAL_GPU_' . $key;
                defined($name) || define($name, self::text($field . $key));
            }
        }
    }
}
