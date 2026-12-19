<?php

namespace App\Models;

use CodeIgniter\Model;

class RouterConfigModel extends Model
{
    protected $table            = 'router_configs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'lab_id',
        'identity',
        'interfaces_json',
        'ip_addresses_json',
        'routes_json',
        'dhcp_pools_json',
        'dhcp_servers_json',
        'firewall_nat_json',
        'queues_json',
        'topologi_json',
        'updated_at',
    ];

    protected $useTimestamps = false;

    public function getByUserAndLab(int $userId, int $labId): ?array
    {
        return $this->where('user_id', $userId)
            ->where('lab_id', $labId)
            ->first();
    }
}
