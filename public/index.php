<?php
declare(strict_types=1);
// UI preview only; no account creation or credential processing.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD'],true)){
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
header('Content-Type: text/html; charset=UTF-8');
if($method==='GET')readfile(__DIR__.'/../prototype/registration/index.html');
