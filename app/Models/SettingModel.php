<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table            = 'settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'setting_key',
        'setting_value',
        'updated_at',
    ];

    protected $useTimestamps = false;

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * @return array<string, string>
     */
    public function getAllSettings(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $defaults = [
            'app_name'              => 'Virtual MikroTik Lab',
            'school_name'           => 'AIJ SMKN 1 Kemlagi',
            'school_icon'           => 'bi-router-fill',
            'school_logo'           => '',
            'allow_public_register' => '0',
        ];

        try {
            $rows = $this->findAll();
            foreach ($rows as $row) {
                $defaults[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        } catch (\Throwable) {
            // Fallback ke default jika tabel belum dimigrasi
        }

        self::$cache = $defaults;

        return self::$cache;
    }

    public function setSetting(string $key, ?string $value): void
    {
        $now      = date('Y-m-d H:i:s');
        $existing = $this->where('setting_key', $key)->first();

        if ($existing) {
            $this->update($existing['id'], [
                'setting_value' => (string) ($value ?? ''),
                'updated_at'    => $now,
            ]);
        } else {
            $this->insert([
                'setting_key'   => $key,
                'setting_value' => (string) ($value ?? ''),
                'updated_at'    => $now,
            ]);
        }

        self::clearCache();
    }
}
