<?php
namespace Symfony\Component\Mailer\Transport\Smtp;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Exception\TransportException;

class SmtpTransport extends AbstractTransport {
    protected string $host;
    protected int $port;
    protected ?bool $tls;
    /** @var resource|null */
    protected $socket = null;
    protected int $timeout = 10;

    public function __construct(string $host = "localhost", int $port = 25, ?bool $tls = null) {
        $this->host = $host;
        $this->port = $port;
        $this->tls = $tls;
    }

    public function setTimeout(int $timeout): self {
        $this->timeout = $timeout;
        return $this;
    }

    protected function start(): void {
        if ($this->socket !== null) {
            return;
        }
        $remote = ($this->port === 465 || $this->tls === true) ? sprintf("ssl://%s:%d", $this->host, $this->port) : sprintf("tcp://%s:%d", $this->host, $this->port);
        
        $context = stream_context_create([
            "ssl" => [
                "verify_peer" => false,
                "verify_peer_name" => false,
                "allow_self_signed" => true,
            ]
        ]);

        $errno = 0;
        $errstr = "";
        $this->socket = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new TransportException(sprintf("Connection to \"%s\" failed: %s (code %d)", $remote, $errstr, $errno));
        }

        stream_set_timeout($this->socket, $this->timeout);
        $this->assertResponseCode($this->readLine(), [220]);
    }

    public function executeCommand(string $command, array $expectedCodes): string {
        $this->start();
        @fwrite($this->socket, $command);
        $response = $this->readLine();
        $this->assertResponseCode($response, $expectedCodes);
        return $response;
    }

    protected function readLine(): string {
        $response = "";
        while (!feof($this->socket)) {
            $line = @fgets($this->socket, 1024);
            if ($line === false) {
                break;
            }
            $response .= $line;
            if (isset($line[3]) && $line[3] === " ") {
                break;
            }
        }
        return $response;
    }

    protected function assertResponseCode(string $response, array $expectedCodes): void {
        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new TransportException(sprintf("Expected response code \"%s\" but got code \"%d\": %s", implode("/", $expectedCodes), $code, trim($response)));
        }
    }

    protected function doSend(SentMessage $message): void {
        $this->start();
        $this->executeCommand(sprintf("HELO %s\r\n", gethostname() ?: "localhost"), [250]);
        $this->executeCommand(sprintf("MAIL FROM:<%s>\r\n", $message->getEnvelope()->getSender()->getAddress()), [250]);
        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            $this->executeCommand(sprintf("RCPT TO:<%s>\r\n", $recipient->getAddress()), [250, 251]);
        }
        $this->executeCommand("DATA\r\n", [354]);
        
        // Send data
        $raw = $message->toString();
        $raw = preg_replace("/^\./m", "..", $raw); // Dot-stuffing
        @fwrite($this->socket, $raw . "\r\n.\r\n");
        $this->assertResponseCode($this->readLine(), [250]);
    }

    public function stop(): void {
        if ($this->socket !== null) {
            @fwrite($this->socket, "QUIT\r\n");
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    public function __destruct() {
        $this->stop();
    }

    public function __toString(): string {
        return sprintf("smtp://%s:%d", $this->host, $this->port);
    }
}
