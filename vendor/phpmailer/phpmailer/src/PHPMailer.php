<?php
namespace PHPMailer\PHPMailer;

class PHPMailer {
    const CHARSET_UTF8 = 'utf-8';

    public $Priority;
    public $CharSet = 'UTF-8';
    public $ContentType = 'text/html';
    public $Encoding = '8bit';
    public $ErrorInfo = '';
    public $From = 'root@localhost';
    public $FromName = 'Root User';
    public $Sender = '';
    public $Subject = '';
    public $Body = '';
    public $AltBody = '';
    public $Mailer = 'smtp';
    public $Sendmail = '/usr/sbin/sendmail';
    public $Host = 'localhost';
    public $Port = 25;
    public $SMTPSecure = '';
    public $SMTPAuth = false;
    public $Username = '';
    public $Password = '';
    public $Timeout = 30;
    public $SMTPDebug = 0;
    public $SMTPOptions = [];

    protected $to = [];
    protected $cc = [];
    protected $bcc = [];
    protected $ReplyTo = [];
    protected $smtp;

    public function __construct($exceptions = null) {
        $this->smtp = new SMTP();
    }

    public function isSMTP() {
        $this->Mailer = 'smtp';
    }

    public function isHTML($ishtml = true) {
        if ($ishtml) {
            $this->ContentType = 'text/html';
        } else {
            $this->ContentType = 'text/plain';
        }
    }

    public function addAddress($address, $name = '') {
        $this->to[] = [$address, $name];
        return true;
    }

    public function addReplyTo($address, $name = '') {
        $this->ReplyTo[] = [$address, $name];
        return true;
    }

    public function msgHTML($message) {
        $this->isHTML(true);
        $this->Body = $message;
        return true;
    }

    public function setFrom($address, $name = '', $auto = true) {
        $this->From = $address;
        $this->FromName = $name;
        return true;
    }

    public function send() {
        try {
            if (empty($this->to)) {
                throw new Exception('You must provide at least one recipient email address.');
            }

            if ($this->Mailer === 'smtp') {
                return $this->smtpSend();
            } else {
                return $this->mailSend();
            }
        } catch (Exception $e) {
            $this->ErrorInfo = $e->getMessage();
            return false;
        }
    }

    protected function smtpSend() {
        $hosts = explode(';', $this->Host);
        $connected = false;

        foreach ($hosts as $host) {
            $prefix = '';
            $port = $this->Port;

            if ($this->SMTPSecure === 'ssl') {
                $prefix = 'ssl://';
            }

            if ($this->smtp->connect($prefix . $host, $port, $this->Timeout, $this->SMTPOptions)) {
                $connected = true;
                break;
            }
        }

        if (!$connected) {
            throw new Exception('SMTP connect() failed.');
        }

        if (!$this->smtp->hello($_SERVER['SERVER_NAME'] ?? 'localhost')) {
            throw new Exception('SMTP EHLO/HELO failed.');
        }

        if ($this->SMTPSecure === 'tls') {
            if (!$this->smtp->startTLS()) {
                throw new Exception('STARTTLS failed.');
            }
            if (!$this->smtp->hello($_SERVER['SERVER_NAME'] ?? 'localhost')) {
                throw new Exception('SMTP EHLO after STARTTLS failed.');
            }
        }

        if ($this->SMTPAuth) {
            if (!$this->smtp->authenticate($this->Username, $this->Password)) {
                throw new Exception('SMTP Authentication failed.');
            }
        }

        if (!$this->smtp->mail($this->From)) {
            throw new Exception('MAIL FROM failed: ' . $this->From);
        }

        foreach ($this->to as $to) {
            if (!$this->smtp->recipient($to[0])) {
                throw new Exception('RCPT TO failed: ' . $to[0]);
            }
        }

        $header = "MIME-Version: 1.0\r\n";
        $header .= "Content-Type: " . $this->ContentType . "; charset=" . $this->CharSet . "\r\n";
        $header .= "From: " . $this->encodeHeader($this->FromName) . " <" . $this->From . ">\r\n";
        $header .= "To: " . $this->encodeHeader($this->to[0][1] ?? '') . " <" . $this->to[0][0] . ">\r\n";
        $header .= "Subject: " . $this->encodeHeader($this->Subject) . "\r\n";

        $fullMsg = $header . "\r\n" . $this->Body;

        if (!$this->smtp->data($fullMsg)) {
            throw new Exception('DATA command failed.');
        }

        $this->smtp->quit();
        return true;
    }

    protected function mailSend() {
        $toStr = $this->to[0][0];
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: " . $this->ContentType . "; charset=" . $this->CharSet . "\r\n";
        $headers .= "From: " . $this->encodeHeader($this->FromName) . " <" . $this->From . ">\r\n";

        return @mail($toStr, $this->Subject, $this->Body, $headers);
    }

    protected function encodeHeader($str) {
        return '=?' . $this->CharSet . '?B?' . base64_encode($str) . '?=';
    }
}
