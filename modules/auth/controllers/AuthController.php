<?php

namespace Modules\Auth\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            $this->redirect('dashboard');
        }
        $this->view('auth/login', [
            'pageTitle'  => 'Log in',
            'needsSetup' => $this->userCount() === 0,
        ], 'layouts/auth');
    }

    public function login(): void
    {
        if (Auth::check()) {
            $this->redirect('dashboard');
        }
        $username = $this->input('username');
        $password = (string) $this->post('password', '');

        if ($username === '' || $password === '') {
            Flash::set('danger', 'Enter your username and password.');
            $this->redirect('auth/login');
        }

        if (Auth::attempt($username, $password)) {
            ActivityLog::record('login', 'user', Auth::id());
            $this->redirect('dashboard');
        }

        Flash::set('danger', 'Invalid username or password.');
        $this->redirect('auth/login');
    }

    public function logout(): void
    {
        ActivityLog::record('logout', 'user', Auth::id());
        Auth::logout();
        $this->redirect('auth/login');
    }

    public function showSetup(): void
    {
        if ($this->userCount() > 0) {
            $this->redirect('auth/login');
        }
        $this->view('auth/setup', ['pageTitle' => 'Initial setup'], 'layouts/auth');
    }

    public function setup(): void
    {
        if ($this->userCount() > 0) {
            $this->redirect('auth/login');
        }

        $data = $_POST;
        $validator = (new Validator($data))
            ->required('owner1_name', 'Owner 1 name')
            ->required('owner1_username', 'Owner 1 username')
            ->required('owner1_password', 'Owner 1 password')
            ->max('owner1_username', 60, 'Owner 1 username')
            ->email('owner1_email', 'Owner 1 email');

        if (mb_strlen((string) ($data['owner1_password'] ?? '')) < 8) {
            $validator->add('owner1_password', 'Password must be at least 8 characters.');
        }
        if (($data['owner1_password'] ?? '') !== ($data['owner1_password_confirm'] ?? '')) {
            $validator->add('owner1_password_confirm', 'Passwords do not match.');
        }

        $hasSecond = trim((string) ($data['owner2_username'] ?? '')) !== '';
        if ($hasSecond) {
            $validator->required('owner2_name', 'Owner 2 name')->required('owner2_password', 'Owner 2 password')
                ->email('owner2_email', 'Owner 2 email');
            if (mb_strlen((string) ($data['owner2_password'] ?? '')) < 8) {
                $validator->add('owner2_password', 'Password must be at least 8 characters.');
            }
            if (($data['owner2_password'] ?? '') !== ($data['owner2_password_confirm'] ?? '')) {
                $validator->add('owner2_password_confirm', 'Passwords do not match.');
            }
        }

        if ($validator->fails()) {
            $this->view('auth/setup', [
                'pageTitle' => 'Initial setup',
                'errors'    => $validator->errors(),
                'old'       => $data,
            ], 'layouts/auth');
            return;
        }

        try {
            Database::transaction(function () use ($data, $hasSecond) {
                $pdo = Database::connection();
                $insertUser = $pdo->prepare(
                    'INSERT INTO users (name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
                );
                $insertOwner = $pdo->prepare('INSERT INTO owners (user_id, name) VALUES (?, ?)');
                $insertShare = $pdo->prepare(
                    'INSERT INTO ownership_shares (owner_id, share_percent, effective_date, notes) VALUES (?, ?, ?, ?)'
                );

                $accounts = [
                    ['name' => $data['owner1_name'], 'username' => $data['owner1_username'],
                     'email' => $data['owner1_email'] ?? '', 'password' => $data['owner1_password']],
                ];
                if ($hasSecond) {
                    $accounts[] = ['name' => $data['owner2_name'], 'username' => $data['owner2_username'],
                        'email' => $data['owner2_email'] ?? '', 'password' => $data['owner2_password']];
                }

                $share = count($accounts) === 2 ? 50.000 : 100.000;
                foreach ($accounts as $account) {
                    $insertUser->execute([
                        $account['name'],
                        $account['username'],
                        $account['email'] !== '' ? $account['email'] : null,
                        password_hash($account['password'], PASSWORD_DEFAULT),
                        'owner',
                    ]);
                    $userId = (int) $pdo->lastInsertId();
                    $insertOwner->execute([$userId, $account['name']]);
                    $ownerId = (int) $pdo->lastInsertId();
                    $insertShare->execute([$ownerId, $share, date('Y-m-d'), 'Initial ownership arrangement']);
                }
            });
        } catch (\PDOException $e) {
            error_log((string) $e);
            Flash::set('danger', 'Setup failed. A username or email may already be in use.');
            $this->redirect('auth/setup');
        }

        ActivityLog::record('initial_setup', 'user', null, 'Owner accounts created');
        Flash::set('success', 'Owner accounts created. You can now log in.');
        $this->redirect('auth/login');
    }

    private function userCount(): int
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }
}
