<?php
use ProWebs\Gpu\V209\GpuSetup;
if (!defined('IS_ADMIN_FLAG') || !IS_ADMIN_FLAG) {
    exit;
}

if (!class_exists(GpuSetup::class, false)) {
    require_once dirname(__DIR__) . '/catalog/includes/classes/GpuSetup.php';
}

class ScriptedInstaller extends \Zencart\PluginSupport\ScriptedInstaller
{
    protected function executeInstall()
    {
        $version = defined('PROJECT_VERSION_MAJOR') && defined('PROJECT_VERSION_MINOR')
            ? PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR : '';
        $manifest = require dirname(__DIR__) . '/manifest.php';
        if (!preg_match('/^[0-9]\.[0-9]\.[0-9]$/D', $version)
            || !in_array('v' . str_replace('.', '', $version), $manifest['zcVersions'], true)) {
            if (!class_exists('GpuLanguage', false)) {
                require_once dirname(__DIR__) . '/catalog/includes/classes/GpuLanguage.php';
            }
            $this->errorContainer->addError('error', GpuLanguage::text('unsupported_version'), true);
            return false;
        }
        GpuSetup::install();
        return true;
    }

    protected function executeUpgrade($oldVersion)
    {
        return $this->executeInstall();
    }

    protected function executeUninstall()
    {
        GpuSetup::remove();
        return true;
    }
}
