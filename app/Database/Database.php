<?php
declare(strict_types=1);

namespace App\Database;

use App\Config\Env;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

final class Database
{
    private const DEADLOCK_ERROR_CODE = 1213;
    private const MAX_DEADLOCK_ATTEMPTS = 5;
    private const RETRY_DELAY_MIN_MICROSECONDS = 20_000;
    private const RETRY_DELAY_MAX_MICROSECONDS = 80_000;

    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            Env::required('DB_HOST'),
            Env::required('DB_PORT'),
            Env::required('DB_DATABASE'),
            Env::required('DB_CHARSET')
        );

        self::$connection = new PDO(
            $dsn,
            Env::required('DB_USERNAME'),
            Env::required('DB_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        return self::$connection;
    }

    /**
     * @param array<string|int, mixed> $parameters
     */
    public static function statement(string $sql, array $parameters = []): PDOStatement
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    /**
     * @param array<string|int, mixed> $parameters
     * @return array<string, mixed>|null
     */
    public static function fetchOne(string $sql, array $parameters = []): ?array
    {
        $row = self::statement($sql, $parameters)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string|int, mixed> $parameters
     * @return array<int, array<string, mixed>>
     */
    public static function fetchAll(string $sql, array $parameters = []): array
    {
        return self::statement($sql, $parameters)->fetchAll();
    }

    /**
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     * @throws Throwable
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();

        if ($pdo->inTransaction()) {
            return $callback($pdo);
        }

        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * 여러 사용자가 동시에 저장하다 교착 상태로 취소되면 처음부터 다시 시도한다.
     * 콜백이 여러 번 실행될 수 있으므로 메시지 발송처럼 되돌릴 수 없는 작업에는 쓰지 않는다.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     * @throws Throwable
     */
    public static function transactionWithRetry(callable $callback): mixed
    {
        // 바깥 트랜잭션이 있으면 일부만 다시 실행할 수 없으므로 바깥쪽에 맡긴다
        $maxAttempts = self::connection()->inTransaction() ? 1 : self::MAX_DEADLOCK_ATTEMPTS;

        for ($attempt = 1; ; $attempt++) {
            try {
                return self::transaction($callback);
            } catch (PDOException $e) {
                if ($attempt >= $maxAttempts || !self::isDeadlock($e)) {
                    throw $e;
                }

                usleep(random_int(self::RETRY_DELAY_MIN_MICROSECONDS, self::RETRY_DELAY_MAX_MICROSECONDS));
            }
        }
    }

    private static function isDeadlock(PDOException $e): bool
    {
        return (int)($e->errorInfo[1] ?? 0) === self::DEADLOCK_ERROR_CODE;
    }
}
