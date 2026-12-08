<?php

declare(strict_types=1);

namespace WorkOS;

// Only an isolated session test loads this file. In FIPS mode, the OpenSSL
// of some Linux distributions permits RSA encryption only with OAEP padding.
// It refuses RSA encryption with no padding. PHP looks for a function in the
// namespace of the caller first. Thus, for the SDK code, this function takes
// the place of the PHP function with the same name. It refuses the same
// operations as that OpenSSL, and it changes no other operation.
function openssl_public_encrypt(
    string $data,
    mixed &$encrypted_data,
    mixed $public_key,
    int $padding = OPENSSL_PKCS1_PADDING,
): bool {
    if ($padding !== OPENSSL_PKCS1_OAEP_PADDING) {
        return false;
    }

    return \openssl_public_encrypt($data, $encrypted_data, $public_key, $padding);
}
