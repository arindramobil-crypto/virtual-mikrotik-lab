<?php

namespace Tests\Unit;

use App\Libraries\AutoGrader;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AutoGraderTest extends CIUnitTestCase
{
    /** @return array<string, mixed> */
    private function fullConfig(): array
    {
        return [
            'identity'          => 'R1-SMKN1-Siswa1',
            'interfaces_json'   => json_encode([['name' => 'ether1'], ['name' => 'ether2']]),
            'ip_addresses_json' => json_encode([
                ['address' => '192.168.100.2/24', 'interface' => 'ether1'],
                ['address' => '192.168.10.1/24', 'interface' => 'ether2'],
            ]),
            'routes_json'       => json_encode([['dst_address' => '0.0.0.0/0', 'gateway' => '192.168.100.1']]),
            'dhcp_pools_json'   => json_encode([['name' => 'pool_lan', 'ranges' => '192.168.10.10-192.168.10.50']]),
            'dhcp_servers_json' => json_encode(['servers' => [['name' => 'dhcp_lan', 'interface' => 'ether2', 'address_pool' => 'pool_lan']]]),
            'firewall_nat_json' => json_encode(['nat' => [['chain' => 'srcnat', 'action' => 'masquerade', 'out_interface' => 'ether1']]]),
            'queues_json'       => json_encode([['name' => 'Limit', 'target' => '192.168.10.0/24', 'max_limit' => '10M/10M']]),
        ];
    }

    public function testNullConfigScoresZero(): void
    {
        $result = AutoGrader::evaluate(null);

        $this->assertSame(0, $result['skor']);
    }

    public function testCompleteConfigScoresFullMarks(): void
    {
        $result = AutoGrader::evaluate($this->fullConfig(), 'siswa1');

        $this->assertSame(100, $result['skor']);
        $this->assertCount(6, $result['items']);
    }

    public function testDefaultIdentityDoesNotScore(): void
    {
        $cfg             = $this->fullConfig();
        $cfg['identity'] = 'MikroTik-siswa1';

        $result = AutoGrader::evaluate($cfg, 'siswa1');

        $this->assertSame(90, $result['skor']);
    }

    public function testDisabledNatRuleDoesNotScore(): void
    {
        $cfg = $this->fullConfig();
        $cfg['firewall_nat_json'] = json_encode(['nat' => [
            ['chain' => 'srcnat', 'action' => 'masquerade', 'out_interface' => 'ether1', 'disabled' => true],
        ]]);

        $result = AutoGrader::evaluate($cfg, 'siswa1');

        $this->assertSame(80, $result['skor']);
    }

    public function testNatOnWrongInterfaceDoesNotScore(): void
    {
        $cfg = $this->fullConfig();
        $cfg['firewall_nat_json'] = json_encode(['nat' => [
            ['chain' => 'srcnat', 'action' => 'masquerade', 'out_interface' => 'ether2'],
        ]]);

        $this->assertSame(80, AutoGrader::evaluate($cfg, 'siswa1')['skor']);
    }

    public function testCustomRubricIsNormalizedTo100(): void
    {
        $result = AutoGrader::evaluate($this->fullConfig(), 'siswa1', ['identity', 'ip_ether2']);

        $this->assertSame(100, $result['skor']);
        $this->assertCount(2, $result['items']);
    }

    public function testCustomRubricPartialScore(): void
    {
        $cfg                = $this->fullConfig();
        $cfg['ip_addresses_json'] = json_encode([]);

        // identity (10) lulus, ip_ether2 (20) gagal => 10 / 30 = 33
        $result = AutoGrader::evaluate($cfg, 'siswa1', ['identity', 'ip_ether2']);

        $this->assertSame(33, $result['skor']);
    }

    public function testUnknownRubricKeysFallBackToDefault(): void
    {
        $result = AutoGrader::evaluate($this->fullConfig(), 'siswa1', ['bukan_kriteria']);

        $this->assertCount(6, $result['items']);
    }
}
