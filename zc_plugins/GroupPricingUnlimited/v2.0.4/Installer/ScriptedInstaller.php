<?php
if (!defined('IS_ADMIN_FLAG') || !IS_ADMIN_FLAG) {
    exit;
}

require_once dirname(__DIR__) . '/catalog/includes/classes/GpuSetup.php';

class ScriptedInstaller extends \Zencart\PluginSupport\ScriptedInstaller
{
    protected function executeInstall()
    {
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
