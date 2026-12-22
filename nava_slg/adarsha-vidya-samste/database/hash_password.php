<?php

echo 'New admin password: ';
$password = trim((string)stream_get_line(STDIN, 4096, PHP_EOL));
echo 'Confirm admin password: ';
$confirmation = trim((string)stream_get_line(STDIN, 4096, PHP_EOL));

if ($password === '' || strlen($password) < 12) {
    fwrite(STDERR, "Password must be at least 12 characters.\n");
    exit(1);
}
if (!hash_equals($password, $confirmation)) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}

$salt = random_bytes(16);
$hash = hash_pbkdf2('sha256', $password, $salt, 210000, 32, true);
$encoded = 'PBKDF2$' . base64_encode($salt) . '$' . base64_encode($hash);
echo $encoded . PHP_EOL;
