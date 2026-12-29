<?php

namespace App\Service\ApiWidget;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Protection SSRF : valide le schéma, résout le DNS et refuse les destinations
 * privées (loopback, RFC1918, link-local, etc.). L'adresse IP retenue est
 * épinglée via l'option HttpClient `resolve` pour empêcher le DNS rebinding.
 */
class SsrfGuard
{
    private const BLOCKED_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '255.255.255.255/32',
        '::/128',
        '::1/128',
        '::ffff:0:0/96',
        '100::/64',
        '2001:db8::/32',
        'fc00::/7',
        'fe80::/10',
        'ff00::/8',
    ];

    private const ALLOWED_SCHEMES = ['http', 'https'];

    /** @var list<string> */
    private array $allowedHosts = [];

    public function __construct(ParameterBagInterface $parameterBag)
    {
        $raw = (string) $parameterBag->get('apiWidgetAllowedHosts');
        foreach (explode(',', $raw) as $host) {
            $host = strtolower(trim($host));
            if ('' !== $host) {
                $this->allowedHosts[] = $host;
            }
        }
    }

    /**
     * @return array{host: string, ip: string|null, scheme: string, port: int}
     *
     * @throws SsrfException
     */
    public function check(string $url): array
    {
        $url = trim($url);
        if ('' === $url) {
            throw new SsrfException('URL vide.');
        }

        if (preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new SsrfException('URL invalide (caractères de contrôle).');
        }

        $parts = parse_url($url);
        if (false === $parts || empty($parts['scheme']) || empty($parts['host'])) {
            throw new SsrfException('URL invalide.');
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            throw new SsrfException('Seuls les schémas http et https sont autorisés.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new SsrfException('Les identifiants dans l\'URL sont interdits.');
        }

        $host = strtolower($parts['host']);
        $host = trim($host, '[]');
        $port = (int) ($parts['port'] ?? ('https' === $scheme ? 443 : 80));

        if ('' === $host || str_contains($host, '/') || str_contains($host, '\\')) {
            throw new SsrfException('Hôte invalide.');
        }

        $allowlisted = in_array($host, $this->allowedHosts, true);

        if (!filter_var($host, \FILTER_VALIDATE_IP)) {
            if (preg_match('/^(localhost|.*\.localhost|.*\.local|.*\.internal)$/i', $host)) {
                if (!$allowlisted) {
                    throw new SsrfException('Hôte local interdit.');
                }
            }

            $ips = $this->resolveIps($host);
            if ([] === $ips) {
                throw new SsrfException('Impossible de résoudre l\'hôte.');
            }
            foreach ($ips as $ip) {
                if (!$allowlisted && $this->isBlockedIp($ip)) {
                    throw new SsrfException('Destination réseau privée interdite.');
                }
            }

            return ['host' => $host, 'ip' => $ips[0], 'scheme' => $scheme, 'port' => $port];
        }

        if (!$allowlisted && $this->isBlockedIp($host)) {
            throw new SsrfException('Destination réseau privée interdite.');
        }

        return ['host' => $host, 'ip' => $host, 'scheme' => $scheme, 'port' => $port];
    }

    public function isBlockedIp(string $ip): bool
    {
        $ip = trim($ip, '[]');
        if (!filter_var($ip, \FILTER_VALIDATE_IP)) {
            return true;
        }

        // IPv4-mapped IPv6 (::ffff:127.0.0.1)
        if (str_contains($ip, '.') && str_contains($ip, ':')) {
            return true;
        }

        foreach (self::BLOCKED_RANGES as $range) {
            if ($this->ipInRange($ip, $range)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function resolveIps(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (!empty($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (!empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        if ([] === $ips) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique($ips));
    }

    private function ipInRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = explode('/', $range, 2);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if (false === $ipBin || false === $subnetBin || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }
        if ($remainder > 0) {
            $mask = (0xFF << (8 - $remainder)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($subnetBin[$bytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}
