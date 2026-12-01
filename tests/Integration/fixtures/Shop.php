<?php

declare(strict_types=1);

/**
 * The WordPress of WP_PATH served over real HTTP: WooCommerce's cookies are only sent that way.
 */
final class Shop
{
    private const string MU_PLUGIN = '/wp-content/mu-plugins/pollora-woocommerce-probe.php';

    /** @var resource */
    private $server;

    private string $url;

    private readonly string $path;

    /** @var array{product: int, cart: int, checkout: int, account: int} */
    public array $ids;

    public function __construct()
    {
        $path = getenv('WP_PATH');

        if (! is_string($path) || ! is_file($path.'/wp-load.php')) {
            throw new RuntimeException('Set WP_PATH to a throwaway WordPress with WooCommerce active.');
        }

        $this->path = $path;
        $this->ids = $this->prepare();

        if (! is_dir(dirname($path.self::MU_PLUGIN))) {
            mkdir(dirname($path.self::MU_PLUGIN));
        }

        file_put_contents($path.self::MU_PLUGIN, sprintf("<?php\nrequire %s;\n", var_export(__DIR__.'/probe.php', true)));

        $this->serve();
    }

    /**
     * @param  array<string, string>  $cookies
     * @return array{private: ?string, cookies: array<string, string>}
     */
    public function get(string $query, array $cookies = []): array
    {
        $header = implode('; ', array_map(
            static fn (string $name, string $value): string => $name.'='.rawurlencode($value),
            array_keys($cookies),
            $cookies,
        ));

        file_get_contents($this->url.'/?'.$query, false, stream_context_create(['http' => [
            'header' => $header === '' ? '' : 'Cookie: '.$header,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]));

        $private = null;
        $set = [];

        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('/^X-Private-Response:\s*(\w+)/i', $line, $matches) === 1) {
                $private = $matches[1];
            }

            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $matches) === 1) {
                $set[$matches[1]] = rawurldecode($matches[2]);
            }
        }

        return ['private' => $private, 'cookies' => $set];
    }

    public function close(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        unlink($this->path.self::MU_PLUGIN);
    }

    /**
     * @return array{product: int, cart: int, checkout: int, account: int}
     */
    private function prepare(): array
    {
        $output = [];
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/prepare.php').' '.escapeshellarg($this->path), $output, $status);

        /** @var array{product: int, cart: int, checkout: int, account: int}|null $ids */
        $ids = json_decode((string) end($output), true);

        if ($status !== 0 || ! is_array($ids)) {
            throw new RuntimeException("Could not prepare the shop:\n".implode("\n", $output));
        }

        return $ids;
    }

    private function serve(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $pipes = [];
        $this->server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', $this->path],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        $this->url = 'http://'.$address;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('tcp://'.$address);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100_000);
        }

        throw new RuntimeException('The PHP server did not start.');
    }
}
