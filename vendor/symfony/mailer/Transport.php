<?php
namespace Symfony\Component\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;

class Transport {
    public static function fromDsn(string $dsn): TransportInterface {
        $parts = parse_url($dsn);
        if ($parts === false || !isset($parts["scheme"])) {
            throw new InvalidArgumentException(sprintf("The \"%s\" mailer DSN is invalid.", $dsn));
        }

        $scheme = $parts["scheme"];
        $host = $parts["host"] ?? "localhost";
        $port = $parts["port"] ?? 0;
        $user = isset($parts["user"]) ? urldecode($parts["user"]) : "";
        $pass = isset($parts["pass"]) ? urldecode($parts["pass"]) : "";

        if ($scheme === "smtp" || $scheme === "smtps") {
            $tls = ($scheme === "smtps" || $port === 465);
            $transport = new EsmtpTransport($host, $port, $tls);
            if ($user !== "") $transport->setUsername($user);
            if ($pass !== "") $transport->setPassword($pass);
            return $transport;
        }

        if ($scheme === "null") {
            return new class extends Transport\AbstractTransport {
                protected function doSend(SentMessage $message): void {}
                public function __toString(): string { return "null://"; }
            };
        }

        throw new InvalidArgumentException(sprintf("The \"%s\" scheme is not supported.", $scheme));
    }
}
