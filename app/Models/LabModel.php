<?php

namespace App\Models;

use CodeIgniter\Model;

class LabModel extends Model
{
    protected $table            = 'labs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'judul',
        'deskripsi',
        'topologi_json',
        'topologi_template_json',
        'mode_topologi',
        'rubrik_json',
        'status_aktif',
    ];

    protected $useTimestamps = false;

    public function getActiveLabs(): array
    {
        return $this->where('status_aktif', 1)->orderBy('id', 'ASC')->findAll();
    }
}
