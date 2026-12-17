<?php

function wp_umbrella_get_headers()
{
    $headers = [];

    foreach ($_SERVER as $name => $value) {
        if (substr($name, 0, 5) === 'HTTP_') {
            $headers[str_replace('_', '-', strtolower(substr($name, 5)))] = $value;
        }
    }

    // Some handlers (LiteSpeed LSAPI) return only the standard headers from getallheaders().
    if (function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $name => $value) {
            $headers[strtolower($name)] = $value;
        }
    }

    return $headers;
}


function wp_umbrella_get_parameters($method = 'POST')
{
    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if ($data === null) {
            return $_POST;
        }
        return $data;
    } elseif ($method === 'GET') {
        return $_GET;
    }
}
