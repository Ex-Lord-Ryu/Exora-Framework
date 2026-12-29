<?php

declare(strict_types=1);

namespace Exora\Validation;

/**
 * The passwords tried first by anyone guessing: the "uncommon_password" rule.
 */
class CommonPasswords
{
    private const WORDS = [
        'password', 'password1', 'password12', 'password123', 'passw0rd', 'p@ssword', 'p@ssw0rd', 'passwords',
        '12345678', '123456789', '1234567890', '123123123', '12344321', '87654321', '987654321', '11223344',
        'qwertyui', 'qwertyuiop', 'qwerty123', 'qwerty12', '1qaz2wsx', '1q2w3e4r', '1q2w3e4r5t', 'qazwsxedc', 'asdfghjk', 'asdfghjkl', 'zxcvbnm1',
        'abc12345', 'abcd1234', 'abc123456', 'a1234567', 'a12345678', 'aa123456', '123qweasd',
        'iloveyou', 'iloveyou1', 'sunshine', 'princess', 'football', 'baseball', 'superman', 'trustno1', 'whatever', 'computer', 'internet', 'starwars',
        'welcome1', 'welcome123', 'letmein1', 'admin123', 'admin1234', 'administrator', 'root1234', 'changeme', 'default123',
        'sayang123', 'sayangku', 'bismillah', 'indonesia', 'indonesia123', 'rahasia1', 'rahasia12', 'katasandi', 'katasandi123',
        'jakarta123', 'bandung123', 'surabaya', 'anakku123', 'doraemon', 'sukses123', 'admin12345', 'user1234', 'test1234',
    ];

    public static function has(string $password): bool
    {
        $password = mb_strtolower($password);

        // One character over and over is as easy as any list entry.
        return in_array($password, self::WORDS, true) || preg_match('/^(.)\1+$/us', $password) === 1;
    }
}
