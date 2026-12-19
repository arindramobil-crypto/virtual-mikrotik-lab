<?php

namespace Tests\Unit;

use App\Libraries\RouterConfigValidator;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class RouterConfigValidatorTest extends CIUnitTestCase
{
    public function testCalculateNetwork(): void
    {
        $this->assertSame('192.168.10.0', RouterConfigValidator::calculateNetwork('192.168.10.77/24'));
        $this->assertSame('10.0.0.0', RouterConfigValidator::calculateNetwork('10.1.2.3/8'));
        $this->assertSame('192.168.10.64', RouterConfigValidator::calculateNetwork('192.168.10.70/26'));
    }

    /**
     * @dataProvider invalidCidrProvider
     */
    public function testCalculateNetworkRejectsInvalid(string $cidr): void
    {
        $this->assertNull(RouterConfigValidator::calculateNetwork($cidr));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCidrProvider(): iterable
    {
        yield 'octet > 255' => ['192.168.10.999/24'];
        yield 'tanpa prefix' => ['192.168.10.1'];
        yield 'prefix > 32' => ['192.168.10.1/33'];
        yield 'prefix bukan angka' => ['192.168.10.1/ab'];
        yield 'bukan ip' => ['abc/24'];
    }

    public function testIpRange(): void
    {
        $this->assertTrue(RouterConfigValidator::isValidIpRange('192.168.10.10-192.168.10.50'));
        $this->assertTrue(RouterConfigValidator::isValidIpRange('192.168.10.10-192.168.10.10'));
        $this->assertFalse(RouterConfigValidator::isValidIpRange('192.168.10.50-192.168.10.10'));
        $this->assertFalse(RouterConfigValidator::isValidIpRange('192.168.10.10'));
        $this->assertFalse(RouterConfigValidator::isValidIpRange('a-b'));
    }

    public function testMaxLimit(): void
    {
        $this->assertTrue(RouterConfigValidator::isValidMaxLimit('10M/10M'));
        $this->assertTrue(RouterConfigValidator::isValidMaxLimit('512k/2M'));
        $this->assertFalse(RouterConfigValidator::isValidMaxLimit('10M'));
        $this->assertFalse(RouterConfigValidator::isValidMaxLimit('invalid'));
    }

    public function testDhcpServerMustReferenceExistingPool(): void
    {
        $result = (new RouterConfigValidator())->validateAndNormalize([
            'identity'          => 'R1',
            'interfaces_json'   => [['name' => 'ether2', 'type' => 'ether']],
            'dhcp_servers_json' => ['servers' => [['name' => 'd1', 'interface' => 'ether2', 'address_pool' => 'tidak_ada']]],
        ]);

        $this->assertFalse($result['valid']);
    }

    public function testValidPayloadComputesNetwork(): void
    {
        $result = (new RouterConfigValidator())->validateAndNormalize([
            'identity'          => 'R1',
            'interfaces_json'   => [['name' => 'ether2', 'type' => 'ether']],
            'ip_addresses_json' => [['address' => '192.168.10.1/24', 'interface' => 'ether2']],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('192.168.10.0', $result['normalized']['ip_addresses_json'][0]['network']);
    }

    public function testRakitSendiriTemplateStartsDisconnected(): void
    {
        $lab = [
            'mode_topologi'          => 'rakit_sendiri',
            'topologi_template_json' => json_encode([
                'nodes' => [['id' => 'a', 'type' => 'router', 'label' => 'R', 'x' => 1, 'y' => 2]],
                'links' => [['id' => 'l', 'from' => 'a', 'to' => 'a', 'connected' => true]],
            ]),
        ];

        $topo = RouterConfigValidator::buildTopologyFromLab($lab);

        $this->assertFalse($topo['links'][0]['connected']);
        $this->assertSame(1, $topo['nodes'][0]['x']);
    }
}
