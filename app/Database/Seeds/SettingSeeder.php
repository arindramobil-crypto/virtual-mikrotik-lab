<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run()
    {
        $now      = date('Y-m-d H:i:s');
        $defaults = [
            'app_name'              => 'Virtual MikroTik Lab',
            'school_name'           => 'AIJ SMKN 1 Kemlagi',
            'school_icon'           => 'bi-router-fill',
            'school_logo'           => '',
            'allow_public_register' => '0',
        ];

        $builder = $this->db->table('settings');
        foreach ($defaults as $key => $val) {
            $exists = $builder->where('setting_key', $key)->countAllResults();
            if ($exists === 0) {
                $builder->insert([
                    'setting_key'   => $key,
                    'setting_value' => $val,
                    'updated_at'    => $now,
                ]);
            }
        }
    }
}
