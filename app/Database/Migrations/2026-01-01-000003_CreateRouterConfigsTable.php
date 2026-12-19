<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRouterConfigsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'lab_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'identity' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'default'    => 'MikroTik',
            ],
            'interfaces_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'ip_addresses_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'routes_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'dhcp_pools_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'dhcp_servers_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'firewall_nat_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'queues_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'lab_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lab_id', 'labs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('router_configs', true);
    }

    public function down()
    {
        $this->forge->dropTable('router_configs', true);
    }
}
