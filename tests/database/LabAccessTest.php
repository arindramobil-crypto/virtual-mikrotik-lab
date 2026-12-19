<?php

namespace Tests\Database;

use App\Libraries\LabAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Menguji hak akses siswa ke Lab (penugasan kelas, status lab, deadline).
 * Berjalan pada database uji terpisah (lihat phpunit.dist.xml), bukan database dev.
 *
 * @internal
 */
final class LabAccessTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private int $classA;
    private int $classB;
    private int $studentA;
    private int $studentB;
    private int $studentNoClass;

    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->db;
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['lab_assignments', 'submissions', 'router_configs', 'labs', 'users', 'classes'] as $table) {
            $db->table($table)->truncate();
        }
        $db->query('SET FOREIGN_KEY_CHECKS = 1');

        $db->table('classes')->insert(['nama_kelas' => 'KELAS-A', 'jurusan' => 'TJKT', 'tahun_ajaran' => '2026/2027']);
        $this->classA = (int) $db->insertID();
        $db->table('classes')->insert(['nama_kelas' => 'KELAS-B', 'jurusan' => 'TJKT', 'tahun_ajaran' => '2026/2027']);
        $this->classB = (int) $db->insertID();

        $this->studentA       = $this->makeUser('sa', $this->classA);
        $this->studentB       = $this->makeUser('sb', $this->classB);
        $this->studentNoClass = $this->makeUser('snc', null);

        // Lab 1: aktif, ditugaskan ke kelas A tanpa deadline
        $this->makeLab(1, 1);
        $this->assign(1, $this->classA, null);
        // Lab 2: NONAKTIF walau ditugaskan
        $this->makeLab(2, 0);
        $this->assign(2, $this->classA, null);
        // Lab 3: aktif tetapi tidak ditugaskan ke siapa pun
        $this->makeLab(3, 1);
        // Lab 4: deadline sudah lewat
        $this->makeLab(4, 1);
        $this->assign(4, $this->classA, '2020-01-01 00:00:00');
        // Lab 5: deadline masih jauh
        $this->makeLab(5, 1);
        $this->assign(5, $this->classA, '2999-01-01 00:00:00');
    }

    private function makeUser(string $username, ?int $classId): int
    {
        $this->db->table('users')->insert([
            'nama'         => strtoupper($username),
            'username'     => $username,
            'nis'          => 'nis-' . $username,
            'password'     => password_hash('x', PASSWORD_DEFAULT),
            'role'         => 'siswa',
            'class_id'     => $classId,
            'status_aktif' => 1,
        ]);

        return (int) $this->db->insertID();
    }

    private function makeLab(int $id, int $aktif): void
    {
        $this->db->table('labs')->insert(['id' => $id, 'judul' => "Lab {$id}", 'status_aktif' => $aktif]);
    }

    private function assign(int $labId, int $classId, ?string $deadline): void
    {
        $this->db->table('lab_assignments')->insert([
            'lab_id' => $labId, 'class_id' => $classId, 'deadline' => $deadline, 'is_active' => 1,
        ]);
    }

    public function testAssignedLabIsAccessible(): void
    {
        $r = LabAccess::authorize($this->studentA, 1);

        $this->assertTrue($r['ok']);
        $this->assertSame(1, (int) $r['lab']['id']);
    }

    public function testUnassignedLabIsForbidden(): void
    {
        $r = LabAccess::authorize($this->studentA, 3);

        $this->assertFalse($r['ok']);
        $this->assertSame(403, $r['status']);
    }

    public function testOtherClassCannotAccess(): void
    {
        $this->assertFalse(LabAccess::authorize($this->studentB, 1)['ok']);
        $this->assertFalse(LabAccess::authorize($this->studentB, 1, true)['ok']);
    }

    public function testInactiveLabIsNotFound(): void
    {
        $r = LabAccess::authorize($this->studentA, 2);

        $this->assertFalse($r['ok']);
        $this->assertSame(404, $r['status']);
    }

    public function testNonexistentLabIsNotFound(): void
    {
        $this->assertSame(404, LabAccess::authorize($this->studentA, 999)['status']);
    }

    public function testStudentWithoutClassIsForbidden(): void
    {
        $r = LabAccess::authorize($this->studentNoClass, 1);

        $this->assertFalse($r['ok']);
        $this->assertSame(403, $r['status']);
    }

    public function testPastDeadlineBlocksWriteButAllowsRead(): void
    {
        $this->assertTrue(LabAccess::authorize($this->studentA, 4, false)['ok']);

        $write = LabAccess::authorize($this->studentA, 4, true);
        $this->assertFalse($write['ok']);
        $this->assertSame(403, $write['status']);
        $this->assertStringContainsString('Batas waktu', $write['message']);
    }

    public function testFutureDeadlineAllowsWrite(): void
    {
        $this->assertTrue(LabAccess::authorize($this->studentA, 5, true)['ok']);
    }

    public function testDeadlineUsesInjectedClock(): void
    {
        $before = strtotime('2999-01-01 00:00:00') - 60;
        $after  = strtotime('2999-01-01 00:00:00') + 60;

        $this->assertTrue(LabAccess::authorize($this->studentA, 5, true, $before)['ok']);
        $this->assertFalse(LabAccess::authorize($this->studentA, 5, true, $after)['ok']);
    }

    public function testClassChangeTakesEffectImmediately(): void
    {
        $this->assertTrue(LabAccess::authorize($this->studentA, 1)['ok']);

        // Guru memindahkan siswa A ke kelas B (tanpa login ulang)
        $this->db->table('users')->where('id', $this->studentA)->update(['class_id' => $this->classB]);

        $this->assertSame($this->classB, LabAccess::studentClassId($this->studentA));
        $this->assertFalse(LabAccess::authorize($this->studentA, 1)['ok']);
    }

    public function testDeactivatedAssignmentRemovesAccess(): void
    {
        $this->db->table('lab_assignments')->where('lab_id', 1)->update(['is_active' => 0]);

        $this->assertFalse(LabAccess::authorize($this->studentA, 1)['ok']);
    }
}
