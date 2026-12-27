<?php
if (!class_exists('GpuLanguage', false)) {
    require_once dirname(__DIR__, 4) . '/classes/GpuLanguage.php';
}
return [
    'MODULE_ORDER_TOTAL_GPU_TITLE' => GpuLanguage::text('title'),
    'MODULE_ORDER_TOTAL_GPU_DESCRIPTION' => GpuLanguage::text('description'),
];
