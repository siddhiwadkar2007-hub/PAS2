<?php
namespace PHPMailer\PHPMailer;

class SMTP {
    const VERSION = '6.8.0';
    const CRLF = "\r\n";
    const DEFAULT_PORT = 25;

    protected $smtp_conn;
    protected $error = [];
    protected $helo_rply;
    public $do_debug = 0;
    public $Debugoutput = 'echo';

    public function connect($host, $port = null, $timeout = 30, $options = []) {
        $this->error = [];
        if ($this->connected()) {
            $this->error = ['error' => 'Already connected to a server'];
            return false;
        }

        if (empty($port)) {
            $port = self::DEFAULT_PORT;
        }

        $errno = 0;
        $errstr = '';
        $socket_context = stream_context_create($options);

        set_error_handler([$this, 'errorHandler']);
        $this->smtp_conn = stream_socket_client(
            $host . ':' . $port,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $socket_context
        );
        restore_error_handler();

        if (!is_resource($this->smtp_conn)) {
            $this->error = [
                'error' => 'Failed to connect to server',
                'errno' => $errno,
                'errstr' => $errstr
            ];
            return false;
        }

        stream_set_timeout($this->smtp_conn, $timeout, 0);
        $announce = $this->get_lines();
        return true;
    }

    public function startTLS() {
        if (!$this->sendCommand('STARTTLS', 'STARTTLS', 220)) {
            return false;
        }
        $crypto_method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
            $crypto_method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        }
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $crypto_method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }
        return stream_socket_enable_crypto($this->smtp_conn, true, $crypto_method);
    }

    public function authenticate($username, $password, $authtype = 'LOGIN') {
        if (!$this->connected()) {
            return false;
        }

        if ($authtype === 'LOGIN') {
            if (!$this->sendCommand('AUTH LOGIN', 'AUTH LOGIN', 334)) {
                return false;
            }
            if (!$this->sendCommand('User', base64_encode($username), 334)) {
                return false;
            }
            if (!$this->sendCommand('Password', base64_encode($password), 235)) {
                return false;
            }
        }
        return true;
    }

    public function connected() {
        if (is_resource($this->smtp_conn)) {
            $sock_status = stream_get_meta_data($this->smtp_conn);
            if ($sock_status['eof']) {
                $this->close();
                return false;
            }
            return true;
        }
        return false;
    }

    public function close() {
        $this->error = [];
        $this->helo_rply = null;
        if (is_resource($this->smtp_conn)) {
            fclose($this->smtp_conn);
            $this->smtp_conn = null;
        }
    }

    public function hello($host = '') {
        return $this->sendHello('EHLO', $host) || $this->sendHello('HELO', $host);
    }

    protected function sendHello($hello, $host) {
        $no_edns = false;
        $server_caps = $this->sendCommand($hello, $hello . ' ' . $host, 250);
        if ($server_caps) {
            $this->helo_rply = $this->server_caps;
        }
        return (bool)$server_caps;
    }

    public function mail($from) {
        return $this->sendCommand('MAIL FROM', 'MAIL FROM:<' . $from . '>', 250);
    }

    public function recipient($to) {
        return $this->sendCommand('RCPT TO', 'RCPT TO:<' . $to . '>', [250, 251]);
    }

    public function data($msg_data) {
        if (!$this->sendCommand('DATA', 'DATA', 354)) {
            return false;
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $msg_data));
        foreach ($lines as $line) {
            if (strpos($line, '.') === 0) {
                $line = '.' . $line;
            }
            fputs($this->smtp_conn, $line . self::CRLF);
        }

        return $this->sendCommand('DATA END', '.', 250);
    }

    public function quit() {
        $this->sendCommand('QUIT', 'QUIT', 221);
        $this->close();
    }

    protected function sendCommand($commandlabel, $command, $expect) {
        if (!$this->connected()) {
            return false;
        }
        fputs($this->smtp_conn, $command . self::CRLF);
        $this->server_caps = $this->get_lines();
        $code = (int)substr($this->server_caps, 0, 3);
        if (is_array($expect)) {
            return in_array($code, $expect, true);
        }
        return $code === $expect;
    }

    protected function get_lines() {
        $data = '';
        $endtime = time() + 30;
        while (is_resource($this->smtp_conn) && !feof($this->smtp_conn)) {
            $str = @fgets($this->smtp_conn, 512);
            $data .= $str;
            if (substr($str, 3, 1) === ' ') {
                break;
            }
            $info = stream_get_meta_data($this->smtp_conn);
            if ($info['timed_out'] || time() >= $endtime) {
                break;
            }
        }
        return $data;
    }

    public function getError() {
        return $this->error;
    }

    protected function errorHandler($errno, $errmsg, $errfile, $errline) {
        $this->error = [
            'error' => $errmsg,
            'errno' => $errno,
            'errfile' => $errfile,
            'errline' => $errline
        ];
    }
}
