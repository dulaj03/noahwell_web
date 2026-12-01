<?php
/**
 * NOAHVELLE — Payment Gateway Configuration
 * Staging / QA credentials for Mintpay and Koko.
 * Switch environment to 'production' and replace keys before going live.
 */

return [
    'mintpay' => [
        'environment'         => 'staging', // 'staging' or 'production'
        'base_url'            => 'https://stage.mintpay.lk', // production: https://app.mintpay.lk
        'merchant_id'         => 'sb0001',
        'api_token'           => '0af394cfb59ca9827e8fbf7b6473746d1c9cdad6',
        // Mintpay staging WAF rejects http://localhost in success_url/fail_url.
        // Used only when running locally on localhost/127.0.0.1; live domains use their real URL automatically.
        'staging_return_base' => 'https://noahvelle.lk',
    ],

    'koko' => [
        'environment'    => 'qa', // 'qa' or 'production'
        'endpoint'       => 'https://qaapi.paykoko.com/api/merchants/orderCreate', // prod: https://prodapi.paykoko.com/api/merchants/orderCreate
        'merchant_id'    => 'c8cca514bdfa0582cdc40c9703c71e9d',
        'api_key'        => '83fA5n1xUaj8OKnX23YY5vlni5q39gBi',
        'plugin_name'    => 'customapi',
        'plugin_version' => '1',
        'public_key'     => "-----BEGIN PUBLIC KEY-----\n" . chunk_split('MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDDwDt4Q9B+MEAcxP8pPeTYGh22lvCOxxKEwDuJPAvTtYpfiqU1Ip//njnMgWIpFcpIcqabALPrkHW8eD37SBzQ6R5lfr01xf7lBG3bGqNXZkdXb0txnoXSmPya+B4oGqZc+KWNrKTntY3sNKD6k4tdOeoX83rxb/gnZR5v7WP7WQIDAQAB', 64, "\n") . "-----END PUBLIC KEY-----",
        'private_key'    => "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split('MIICXAIBAAKBgQCQohiRBrdu3+IgRvU0YNfAQOA+oUMnC9Tbtssa0PJ/B9O2bOBOSs+IKZ64Leclmc956k0JR3O1cx7Rjtb36qsCRP0D3vKronsLdAwWbi+GdSVRHK1NpI7Fq0NKcO6dMDZKqWUSW8b8FfNzvDuaxLfa0aSPUV8XfgEHBoFU8cvdRQIDAQABAoGAVHLxGSzsygZbSDFmVvD8yLqYtLkANrpHzQpMSRobnWR6j5e+2LgBuSVkEXJr9p56cFsIJBTeUOIo6n8WsacJteQBv6k3aOIofbwKv/NbcXNzNbzUCqsa7ZAt9dRcNlBgqApO1YFp5NLgeqDSwgzUkYo3M3Ku/+zRW13NnsqIX4ECQQDhWxT4dfOuW64o6VqcqPS6n4NhZYlW0QUVcdptNE7vbt/boSm7z8LlYk2hGnbREYXpQtdkCFlPLZ4aFPPe2j2VAkEApEz1ehM3ZraWD7Y1VcqPphLVo48cyp6jpnPiZfNCiqTCmNdnlhT3MbxXxvyRJh1zmKUrXufOF8243IVzCtdU8QJAOnMLP14oc+Kni0jrDZLs1rKkutBBDNltviAnjQdyKbvSJ/7m+iVq4V/bzps0kgk/eD6z6ugXcefdB9rDXduw+QJAVk+HdUW7CN5KHp7djeAHbnreeDmqKlcEKWEfQed0wVikUZ528ES7RwlmI0ZzCc7W9w1tp0Gm5qJPxqjkMoHEQQJBAIVW6VCi7uhsYh5S2E75okjTo4wV9bsqMvhGxCx3n3kYOmawizD/EYDkbgxfTuBKjtpDLWiC6EhkbiWHBkEwNCk=', 64, "\n") . "-----END RSA PRIVATE KEY-----",
    ],
];
