<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/profile_photo.php';

function learner_page_context(string $returnTarget, array $pageActions = []): array
{
    $user = require_login();
    if (($user['role'] ?? '') !== 'learner') redirect('dashboard.php');

    $pdo = db();
    $activeUser = $pdo->prepare('SELECT role, status, profile_photo FROM users WHERE id = ?');
    $activeUser->execute([(int)$user['id']]);
    $activeUserState = $activeUser->fetch(PDO::FETCH_ASSOC);
    if (!$activeUserState || $activeUserState['role'] !== 'learner' || $activeUserState['status'] !== 'active') {
        logout_current_tab();
        redirect('login.php');
    }

    $user['profile_photo'] = $activeUserState['profile_photo'] ?? null;
    set_current_user($user);
    $error = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try {
            $action = (string)($_POST['action'] ?? '');
            if ($action !== 'upload_profile_photo' && !in_array($action, $pageActions, true)) {
                throw new DomainException('That action is not available on this page.');
            }
            if ($action === 'upload_profile_photo') {
                flash('notice', save_profile_photo($pdo, $user));
                redirect(tab_url($returnTarget));
            }
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            $error = 'Your profile photo could not be saved. Try again.';
        }
    }

    return [
        'pdo' => $pdo,
        'user' => $user,
        'notice' => flash('notice'),
        'error' => $error,
    ];
}
