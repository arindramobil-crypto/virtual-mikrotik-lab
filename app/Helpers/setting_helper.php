<?php

use App\Models\SettingModel;

if (! function_exists('app_setting')) {
    function app_setting(string $key, string $default = ''): string
    {
        $model    = new SettingModel();
        $settings = $model->getAllSettings();

        return isset($settings[$key]) && $settings[$key] !== '' ? $settings[$key] : $default;
    }
}

if (! function_exists('app_brand_icon')) {
    /**
     * Render logo upload custom (jika ada) atau Bootstrap Icon terpilih.
     */
    function app_brand_icon(string $iconClass = 'fs-4 text-info', int $imgSize = 28): string
    {
        $logo = app_setting('school_logo', '');
        if ($logo !== '' && is_file(FCPATH . ltrim($logo, '/'))) {
            $url = esc(base_url($logo), 'attr');
            $alt = esc(app_setting('school_name', 'Logo Sekolah'), 'attr');

            return '<img src="' . $url . '" alt="' . $alt . '" style="width:' . $imgSize . 'px;height:' . $imgSize . 'px;object-fit:contain;" class="rounded flex-shrink-0">';
        }

        $icon = preg_replace('/[^a-zA-Z0-9_-]/', '', app_setting('school_icon', 'bi-router-fill')) ?: 'bi-router-fill';

        return '<i class="bi ' . esc($icon, 'attr') . ' ' . esc($iconClass, 'attr') . ' flex-shrink-0"></i>';
    }
}
