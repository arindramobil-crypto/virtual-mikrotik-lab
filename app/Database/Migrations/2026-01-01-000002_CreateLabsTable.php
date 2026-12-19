<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLabsTable extends Migration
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
            'judul' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'deskripsi' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'topologi_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'status_aktif' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('status_aktif');
        $this->forge->createTable('labs', true);
    }

    public function down()
    {
        $this->forge->dropTable('labs', true);
    }
}
