<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class Database
{
    public static function connect(array $config): \PDO
    {
        $dsn=$config['dsn']??null;
        $user=$config['user']??null;
        $password=$config['password']??null;
        if(!is_string($dsn)||!str_starts_with($dsn,'mysql:')||!is_string($user)||$user===''||!is_string($password)||$password==='')
            throw new \InvalidArgumentException('Invalid MySQL configuration');
        return new \PDO($dsn,$user,$password,[
            \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES=>false,
            \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,
        ]);
    }
}
