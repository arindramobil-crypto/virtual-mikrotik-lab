<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateClassesAndLabAssignments extends Migration
{
    public function up()
    {
        // 1. Tabel classes
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'nama_kelas' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'jurusan' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'default'    => 'TJKT',
            ],
            'tahun_ajaran' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => '2026/2027',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('nama_kelas');
        $this->forge->createTable('classes', true);

        // 2. Perbarui tabel users: class_id, nis, status_aktif
        $userCols = [];
        if (! $this->db->fieldExists('class_id', 'users')) {
            $userCols['class_id'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'role',
            ];
        }
        if (! $this->db->fieldExists('nis', 'users')) {
            $userCols['nis'] = [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'after'      => 'nis_nip',
            ];
        }
        if (! $this->db->fieldExists('status_aktif', 'users')) {
            $userCols['status_aktif'] = [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
                'after'      => 'kelas',
            ];
        }
        if (! empty($userCols)) {
            $this->forge->addColumn('users', $userCols);
        }

        // Tambahkan unique index pada nis & foreign key class_id -> classes.id
        $indexes = $this->db->getIndexData('users');
        if (! isset($indexes['nis']) && ! isset($indexes['users_nis_unique'])) {
            $this->db->query('ALTER TABLE `users` ADD UNIQUE KEY `users_nis_unique` (`nis`)');
        }
        $fks = $this->db->getForeignKeyData('users');
        $hasClassFk = false;
        foreach ($fks as $fk) {
            if (in_array('class_id', (array) ($fk->column_name ?? []), true)) {
                $hasClassFk = true;
                break;
            }
        }
        if (! $hasClassFk) {
            $this->db->query('ALTER TABLE `users` ADD CONSTRAINT `fk_users_class_id` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE');
        }

        // 3. Tabel pivot lab_assignments
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'lab_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'class_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'deadline' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['lab_id', 'class_id']);
        $this->forge->addForeignKey('lab_id', 'labs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('class_id', 'classes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lab_assignments', true);
    }

    public function down()
    {
        $this->forge->dropTable('lab_assignments', true);

        try {
            $this->db->query('ALTER TABLE `users` DROP FOREIGN KEY `fk_users_class_id`');
        } catch (\Throwable) {
        }
        try {
            $this->db->query('ALTER TABLE `users` DROP INDEX `users_nis_unique`');
        } catch (\Throwable) {
        }

        foreach (['class_id', 'nis', 'status_aktif'] as $col) {
            if ($this->db->fieldExists($col, 'users')) {
                $this->forge->dropColumn('users', $col);
            }
        }

        $this->forge->dropTable('classes', true);
    }
}
