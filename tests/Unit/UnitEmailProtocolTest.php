<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Services\EmailAccess;
use App\Modules\Email\Services\EmailHtml;
use App\Modules\Email\Services\ImapMailboxGateway;
use App\Modules\Email\Services\ImapMutation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Connection\Protocols\Response;

class UnitEmailProtocolTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function response(array $data = []): Response
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('validatedData')->andReturn($data);
        $response->shouldReceive('validate')->andReturnSelf();

        return $response;
    }

    public function test_missing_email_schema_hides_feature_without_querying_unit_mail_data(): void
    {
        Schema::shouldReceive('hasTable')->once()->with('unit_email_accounts')->andReturn(false);
        $user = new User(['status' => 'active']);
        $this->assertFalse((new EmailAccess)->enter($user));
    }

    public function test_native_move_never_calls_library_fallback_or_global_expunge(): void
    {
        $protocol = Mockery::mock(ImapProtocol::class);
        $protocol->shouldReceive('getCapabilities')->once()->andReturn($this->response(['IMAP4rev1', 'MOVE']));
        $protocol->shouldReceive('escapeString')->with('Trash')->once()->andReturn('"Trash"');
        $protocol->shouldReceive('requestAndResponse')->with('UID MOVE', ['77', '"Trash"'], true)->once()->andReturn($this->response());
        $protocol->shouldNotReceive('expunge');
        $protocol->shouldNotReceive('moveMessage');
        $protocol->shouldNotReceive('store');
        (new ImapMutation)->delete($protocol, 77, 'Trash');
        $this->addToAssertionCount(1);
    }

    public function test_server_without_safe_targeted_delete_is_refused_before_any_mutation(): void
    {
        $protocol = Mockery::mock(ImapProtocol::class);
        $protocol->shouldReceive('getCapabilities')->once()->andReturn($this->response(['IMAP4rev1']));
        $protocol->shouldNotReceive('store');
        $protocol->shouldNotReceive('copyMessage');
        $protocol->shouldNotReceive('expunge');
        $this->expectException(ValidationException::class);
        (new ImapMutation)->delete($protocol, 77, null);
    }

    public function test_actual_imap_wire_deletes_only_selected_uid_and_preserves_unrelated_deleted_mail(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'email-imap-wire-');
        $fixture = dirname(__DIR__).'/Fixtures/UnitEmailImapServer.php';
        $process = proc_open([PHP_BINARY, $fixture, $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $client = null;
        try {
            stream_set_timeout($pipes[1], 10);
            $address = trim((string) fgets($pipes[1]));
            $this->assertMatchesRegularExpression('/\A127\.0\.0\.1:[0-9]+\z/', $address);
            $port = (int) substr(strrchr($address, ':'), 1);
            $client = (new ClientManager)->make(['host' => '127.0.0.1', 'port' => $port, 'encryption' => false, 'username' => 'fixture', 'password' => 'fixture', 'timeout' => 5]);
            $client->connect();
            $selected = $client->openFolder('INBOX', true);
            $this->assertSame(321, $selected['uidvalidity']);
            (new ImapMutation)->delete($client->getConnection(), 77, 'Trash');
            $client->disconnect();
            $client = null;
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }$pipes = [];
            $this->assertSame(0, proc_close($process));
            $process = null;
            $state = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([88], $state['remaining']);
            $this->assertSame([77], $state['copied']);
            $this->assertContains(88, $state['deleted']);
            $this->assertContains('UID EXPUNGE 77', $state['commands']);
            $this->assertNotContains('EXPUNGE', $state['commands']);
            $this->assertNotContains('CLOSE', $state['commands']);
        } finally {
            if ($client) {
                try {
                    $client->disconnect();
                } catch (\Throwable) {
                }
            }
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }if (is_resource($process)) {
                proc_close($process);
            }if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_actual_adapter_reads_mime_body_and_attachments_without_changing_seen(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'email-imap-read-');
        $process = proc_open([PHP_BINARY, dirname(__DIR__).'/Fixtures/UnitEmailImapServer.php', $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        try {
            stream_set_timeout($pipes[1], 10);
            $address = trim((string) fgets($pipes[1]));
            $port = (int) substr(strrchr($address, ':'), 1);
            $manager = Mockery::mock(ClientManager::class);
            $manager->shouldReceive('make')->once()->andReturnUsing(function (array $options) use ($port) {
                $this->assertTrue($options['validate_cert']);
                $this->assertSame('ssl', $options['encryption']);

                return (new ClientManager)->make([...$options, 'host' => '127.0.0.1', 'port' => $port, 'encryption' => false]);
            });
            $account = new EmailAccount(['imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'imap_username' => 'fixture', 'imap_password' => 'fixture']);
            $gateway = new ImapMailboxGateway($manager, new ImapMutation, new EmailHtml);
            $message = $gateway->message($account, 'INBOX', 77, '321');
            $this->assertSame('Protocol fixture', $message['subject']);
            $this->assertStringContainsString('Hello IMAP', $message['html']);
            $this->assertStringNotContainsString('tracker.test', $message['html']);
            $this->assertSame('note.txt', $message['attachments'][0]['name']);
            $this->assertFalse($message['seen']);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }$pipes = [];
            $this->assertSame(0, proc_close($process));
            $process = null;
            $state = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([], array_values(array_filter($state['commands'], fn ($line) => str_contains($line, ' STORE '))));
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }if (is_resource($process)) {
                proc_close($process);
            }if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
