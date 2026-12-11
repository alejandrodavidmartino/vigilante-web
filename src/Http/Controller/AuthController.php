<?php

declare(strict_types=1);

namespace Vigilante\Http\Controller;

use DateTimeImmutable;
use Vigilante\Config;
use Vigilante\Http\HttpError;
use Vigilante\Http\Session;
use Vigilante\Http\View;
use Vigilante\Storage\UserRepository;

final class AuthController
{
    private const MAX_FAILURES = 5;
    private const FAILURE_WINDOW = '-15 minutes';

    public function __construct(
        private readonly UserRepository $users,
        private readonly View $view,
        private readonly Config $config,
    ) {
    }

    public function showLogin(): string
    {
        return $this->view->render('auth/login', ['title' => 'Entrar', 'email' => '']);
    }

    public function login(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $now = new DateTimeImmutable();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($this->users->countRecentFailures($ip, $now->modify(self::FAILURE_WINDOW)) >= self::MAX_FAILURES) {
            return $this->view->render('auth/login', [
                'title' => 'Entrar', 'email' => $email,
                'error' => 'Demasiados intentos fallidos. Espera unos minutos y vuelve a probar.',
            ], 429);
        }

        $user = $this->users->findByEmail($email);
        // password_verify contra un hash ficticio para que el tiempo de respuesta no delate si el email existe.
        $hash = $user['password_hash'] ?? password_hash($password, PASSWORD_DEFAULT);
        if (!password_verify($password, $hash) || $user === null) {
            $this->users->recordFailure($ip, $now);

            return $this->view->render('auth/login', ['title' => 'Entrar', 'email' => $email, 'error' => 'Email o contraseña incorrectos.'], 401);
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }
        $this->users->clearFailures($ip);
        Session::login((int) $user['id']);
        redirect('/vigilancias');
    }

    public function showRegister(): string
    {
        $this->assertRegistrationOpen();

        return $this->view->render('auth/register', ['title' => 'Crear cuenta', 'email' => '', 'errors' => []]);
    }

    public function register(): string
    {
        $this->assertRegistrationOpen();
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $errors = [];

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $errors['email'] = 'Escribe un email válido.';
        } elseif ($this->users->findByEmail($email) !== null) {
            $errors['email'] = 'Ya hay una cuenta con ese email.';
        }
        if (mb_strlen($password) < 10) {
            $errors['password'] = 'La contraseña debe tener al menos 10 caracteres.';
        } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            $errors['password_confirm'] = 'Las contraseñas no coinciden.';
        }

        if ($errors !== []) {
            return $this->view->render('auth/register', ['title' => 'Crear cuenta', 'email' => $email, 'errors' => $errors], 422);
        }

        Session::login($this->users->create($email, $password));
        Session::flash('Cuenta creada. Añade tu primera vigilancia.');
        redirect('/vigilancias/nueva');
    }

    public function logout(): never
    {
        Session::logout();
        redirect('/login');
    }

    private function assertRegistrationOpen(): void
    {
        if (!$this->config->bool('APP_REGISTRATION', true)) {
            throw HttpError::forbidden('El registro está cerrado en esta instalación.');
        }
    }
}
