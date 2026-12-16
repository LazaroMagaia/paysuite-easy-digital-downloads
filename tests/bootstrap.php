<?php

/**
 * Bootstrap dos testes unitários: não precisa de WordPress nem do EDD.
 * Define stubs mínimos das funções/classes usadas pelo plugin.
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

define('ABSPATH', __DIR__ . '/');
define('PAYSUITE_EDD_DIR', dirname(__DIR__) . '/');

ini_set('error_log', sys_get_temp_dir() . '/paysuite-edd-tests.log');

// ---------- WordPress ----------
class WP_Error
{
    public $code;
    public $message;
    public $data;

    public function __construct($code = '', $message = '', $data = '')
    {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code()
    {
        return $this->code;
    }

    public function get_error_message()
    {
        return $this->message;
    }
}

class WP_REST_Request
{
    private $body;
    private $headers = array();
    private $params = array();

    public function __construct(string $body = '', array $headers = array(), array $params = array())
    {
        $this->body = $body;
        foreach ($headers as $k => $v) {
            $this->headers[strtolower(str_replace('-', '_', $k))] = $v;
        }
        $this->params = $params;
    }

    public function get_body()
    {
        return $this->body;
    }

    public function get_header($key)
    {
        return $this->headers[strtolower(str_replace('-', '_', $key))] ?? null;
    }

    public function get_param($key)
    {
        return $this->params[$key] ?? null;
    }
}

class WP_REST_Response
{
    public $data;
    public $status;

    public function __construct($data = null, $status = 200)
    {
        $this->data = $data;
        $this->status = $status;
    }

    public function get_data()
    {
        return $this->data;
    }

    public function get_status()
    {
        return $this->status;
    }
}

function __($text, $domain = 'default')
{
    return $text;
}

function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

function wp_json_encode($data)
{
    return json_encode($data);
}

function wp_remote_retrieve_response_code($r)
{
    return $r['code'] ?? 0;
}

function wp_remote_retrieve_body($r)
{
    return $r['body'] ?? '';
}

function untrailingslashit($s)
{
    return rtrim($s, '/\\');
}

function rest_url($path = '')
{
    return 'https://example.test/wp-json/' . ltrim($path, '/');
}

function home_url($path = '')
{
    return 'https://example.test' . $path;
}

function wp_salt($scheme = 'auth')
{
    return 'test-salt';
}

function add_action()
{
}

function add_filter()
{
}

function register_rest_route()
{
}

/** Simula wp_remote_request: o teste define $GLOBALS['paysuite_http'] = callable( url, args ). */
function wp_remote_request($url, $args = array())
{
    $GLOBALS['paysuite_http_calls'][] = array('url' => $url, 'args' => $args);
    return call_user_func($GLOBALS['paysuite_http'], $url, $args);
}

// ---------- Easy Digital Downloads ----------
function edd_get_option($key, $default = false)
{
    return $GLOBALS['paysuite_options'][$key] ?? $default;
}

function edd_get_payment($id)
{
    return EDD_Payment::$items[$id] ?? false;
}

function edd_get_payment_meta($id, $key, $single = true)
{
    return $GLOBALS['paysuite_meta'][$id][$key] ?? '';
}

class EDD_Payment
{
    public static $items = array();
    public $ID;
    public $gateway = 'paysuite';
    public $status = 'pending';
    public $total = 50.0;
    public $currency = 'MZN';
    public $transaction_id = '';
    public $notes = array();
    public $saves = 0;

    public function add_note($note)
    {
        $this->notes[] = $note;
    }

    public function save()
    {
        $this->saves++;
    }
}