<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddTopologiJsonToRouterConfigs extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('topologi_json', 'router_configs')) {
            $this->forge->addColumn('router_configs', [
                'topologi_json' => [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'queues_json',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('topologi_json', 'router_configs')) {
            $this->forge->dropColumn('router_configs', 'topologi_json');
        }
    }
}
