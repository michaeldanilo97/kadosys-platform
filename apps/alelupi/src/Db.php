<?php

declare(strict_types=1);

namespace Alelupi;

use PDO;

/**
 * Banco SQLite em storage/alelupi.sqlite: nao precisa criar banco no cPanel.
 * Guarda so o necessario para a area das criancas (apelido, personagem,
 * senha de figurinhas cifrada, estrelas e o amiguinho). Nenhum dado pessoal.
 */
final class Db
{
    private static ?PDO $pdo = null;
    private static ?string $arquivo = null;

    /** Usado pelos testes para trabalhar num banco separado. */
    public static function usarArquivo(string $arquivo): void
    {
        self::$arquivo = $arquivo;
        self::$pdo = null;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $arquivo = self::$arquivo ?? App::storage() . '/alelupi.sqlite';
        $pdo = new PDO('sqlite:' . $arquivo, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 4000');
        self::criarTabelas($pdo);

        return self::$pdo = $pdo;
    }

    private static function criarTabelas(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS perfis (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            apelido TEXT NOT NULL UNIQUE COLLATE NOCASE,
            avatar TEXT NOT NULL,
            senha_hash TEXT NOT NULL,
            criado_em TEXT NOT NULL,
            ultimo_acesso_em TEXT NULL
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS conquistas (
            perfil_id INTEGER NOT NULL REFERENCES perfis(id) ON DELETE CASCADE,
            jogo TEXT NOT NULL,
            chave TEXT NOT NULL,
            estrelas INTEGER NOT NULL,
            vezes INTEGER NOT NULL DEFAULT 1,
            feito_em TEXT NOT NULL,
            PRIMARY KEY (perfil_id, jogo, chave)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS amiguinhos (
            perfil_id INTEGER PRIMARY KEY REFERENCES perfis(id) ON DELETE CASCADE,
            dados TEXT NOT NULL,
            em INTEGER NOT NULL
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS mensagens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            assunto TEXT NOT NULL,
            nome TEXT NOT NULL,
            empresa TEXT NULL,
            email TEXT NOT NULL,
            telefone TEXT NULL,
            mensagem TEXT NOT NULL,
            criado_em TEXT NOT NULL,
            lida_em TEXT NULL
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS tentativas (
            chave TEXT PRIMARY KEY,
            falhas INTEGER NOT NULL,
            desde TEXT NOT NULL
        )');
    }
}
