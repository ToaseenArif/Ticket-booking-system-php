<?php
namespace Symfony\Component\Mailer\Transport\Smtp;
use Symfony\Component\Mailer\Transport\Smtp\Auth\AuthenticatorInterface;
use Symfony\Component\Mailer\Transport\Smtp\Auth\LoginAuthenticator;
use Symfony\Component\Mailer\Transport\Smtp\Auth\PlainAuthenticator;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Exception\TransportException;

class EsmtpTransport extends SmtpTransport {
    private string $username = "";
    private string $password = "";
    /** @var AuthenticatorInterface[] */
    private array $authenticators = [];
    private array $capabilities = [];

    public function __construct(string $host = "localhost", int $port = 0, ?bool $tls = null) {
        if ($port === 0) {
            $port = ($tls === true) ? 465 : 587;
        }
        parent::__construct($host, $port, $tls);
        $this->authenticators = [
            new LoginAuthenticator(),
            new PlainAuthenticator(),
        ];
    }

    public function setUsername(string $username): self {
        $this->username = $username;
        return $this;
    }

    public function getUsername(): string { return $this->username; }

    public function setPassword(string $password): self {
        $this->password = $password;
        return $this;
    }

    public function getPassword(): string { return $this->password; }

    protected function start(): void {
        if ($this->socket !== null) {
            return;
        }
        parent::start();

        // Send EHLO
        $ehlo = $this->executeCommand(sprintf("EHLO %s\r\n", gethostname() ?: "localhost"), [250]);
        $this->parseCapabilities($ehlo);

        // Start TLS if port 587 or STARTTLS is advertised and TLS is not explicit SSL
        if ($this->port === 587 || ($this->tls !== true && isset($this->capabilities["STARTTLS"]))) {
            if (isset($this->capabilities["STARTTLS"])) {
                $this->executeCommand("STARTTLS\r\n", [220]);
                $crypto = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$crypto) {
                    throw new TransportException("Unable to negotiate TLS encryption with SMTP server.");
                }
                // Resend EHLO after TLS
                $ehlo = $this->executeCommand(sprintf("EHLO %s\r\n", gethostname() ?: "localhost"), [250]);
                $this->parseCapabilities($ehlo);
            }
        }

        // Authenticate if credentials are provided
        if ($this->username !== "" && $this->password !== "") {
            $this->authenticate();
        }
    }

    private function parseCapabilities(string $ehloResponse): void {
        $this->capabilities = [];
        $lines = explode("\n", $ehloResponse);
        foreach ($lines as $line) {
            $line = trim(substr($line, 4));
            if ($line !== "") {
                $parts = explode(" ", $line);
                $this->capabilities[strtoupper($parts[0])] = array_slice($parts, 1);
            }
        }
    }

    private function authenticate(): void {
        foreach ($this->authenticators as $authenticator) {
            try {
                $authenticator->authenticate($this);
                return;
            } catch (TransportException $e) {
                // Try next authenticator if available
            }
        }
        throw new TransportException(sprintf("Could not authenticate to SMTP server \"%s\" with user \"%s\".", $this->host, $this->username));
    }

    protected function doSend(SentMessage $message): void {
        $this->start();
        $this->executeCommand(sprintf("MAIL FROM:<%s>\r\n", $message->getEnvelope()->getSender()->getAddress()), [250]);
        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            $this->executeCommand(sprintf("RCPT TO:<%s>\r\n", $recipient->getAddress()), [250, 251]);
        }
        $this->executeCommand("DATA\r\n", [354]);
        
        $raw = $message->toString();
        $raw = preg_replace("/^\./m", "..", $raw);
        @fwrite($this->socket, $raw . "\r\n.\r\n");
        $this->assertResponseCode($this->readLine(), [250]);
    }
}
