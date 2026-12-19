<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddTopologyDesignerFieldsToLabs extends Migration
{
    public function up()
    {
        $fields = [];

        if (! $this->db->fieldExists('topologi_template_json', 'labs')) {
            $fields['topologi_template_json'] = [
                'type'  => 'LONGTEXT',
                'null'  => true,
                'after' => 'topologi_json',
            ];
        }

        if (! $this->db->fieldExists('mode_topologi', 'labs')) {
            $fields['mode_topologi'] = [
                'type'       => 'ENUM',
                'constraint' => ['terhubung', 'rakit_sendiri'],
                'default'    => 'terhubung',
                'after'      => 'topologi_template_json',
            ];
        }

        if (! $this->db->fieldExists('rubrik_json', 'labs')) {
            $fields['rubrik_json'] = [
                'type'  => 'LONGTEXT',
                'null'  => true,
                'after' => 'mode_topologi',
            ];
        }

        if (! empty($fields)) {
            $this->forge->addColumn('labs', $fields);
        }

        // Backfill default template & rubrik untuk lab yang sudah ada
        $defaultTemplate = json_encode([
            'nodes' => [
                ['id' => 'isp-1', 'type' => 'isp', 'label' => 'Cloud / NAT ISP', 'x' => 24, 'y' => 115],
                ['id' => 'router-1', 'type' => 'router', 'label' => 'Router MikroTik', 'x' => 260, 'y' => 105],
                ['id' => 'pc-1', 'type' => 'pc', 'label' => 'PC Client 1', 'x' => 520, 'y' => 30],
                ['id' => 'pc-2', 'type' => 'pc', 'label' => 'PC Client 2', 'x' => 520, 'y' => 195],
            ],
            'links' => [
                ['id' => 'link-1', 'from' => 'isp-1', 'fromPort' => 'wan', 'to' => 'router-1', 'toPort' => 'ether1', 'connected' => true],
                ['id' => 'link-2', 'from' => 'router-1', 'fromPort' => 'ether2', 'to' => 'pc-1', 'toPort' => 'eth0', 'connected' => true],
                ['id' => 'link-3', 'from' => 'router-1', 'fromPort' => 'ether3', 'to' => 'pc-2', 'toPort' => 'eth0', 'connected' => true],
            ],
        ], JSON_UNESCAPED_SLASHES);

        $defaultRubrik = json_encode([
            'identity',
            'ip_ether2',
            'dhcp_active',
            'default_route',
            'nat_masquerade',
            'simple_queue',
        ]);

        $this->db->table('labs')
            ->where('topologi_template_json IS NULL', null, false)
            ->update([
                'topologi_template_json' => $defaultTemplate,
                'mode_topologi'          => 'terhubung',
                'rubrik_json'            => $defaultRubrik,
            ]);
    }

    public function down()
    {
        $cols = [];
        foreach (['topologi_template_json', 'mode_topologi', 'rubrik_json'] as $col) {
            if ($this->db->fieldExists($col, 'labs')) {
                $cols[] = $col;
            }
        }
        if (! empty($cols)) {
            $this->forge->dropColumn('labs', $cols);
        }
    }
}
