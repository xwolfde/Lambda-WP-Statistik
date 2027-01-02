<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

use PDO;
use PDOException;

final class Database {
    private ?PDO $connection = null;

    public function __construct(private readonly Config $config) {
    }

    /** Only return a connection after validating the server and setting UTC. */
    public function connect(): PDO {
        if ($this->connection !== null) {
            return $this->connection;
        }
        if ($this->config->databaseUser === '') {
            throw new DatabaseException('Die Datenbank ist noch nicht eingerichtet.');
        }
        if (!extension_loaded('pdo_mysql')) {
            throw new DatabaseException('Der PHP-Treiber pdo_mysql fehlt.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->config->databaseHost,
            $this->config->databasePort,
            $this->config->databaseName
        );
        try {
            $pdo = new PDO($dsn, $this->config->databaseUser, $this->config->databasePassword(), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                \Pdo\Mysql::ATTR_LOCAL_INFILE => false,
                \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false,
            ]);
            $version = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            if (!$this->config->supportsMysql($version)) {
                throw new DatabaseException('Benötigt wird MySQL ab ' . $this->config->minimumMysql . '.');
            }
            $pdo->exec("SET SESSION time_zone = '+00:00'");
        } catch (PDOException $error) {
            // Driver messages may contain the username, host or database name.
            throw new DatabaseException('Die MySQL-Verbindung konnte nicht eingerichtet werden.');
        }
        $this->connection = $pdo;
        return $pdo;
    }
}
