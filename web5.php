<?php
/**
 * Лабораторная работа №5 - ИСПРАВЛЕННАЯ ВЕРСИЯ
 * Реализована защита от XSS, SQL Injection, CSRF
 */

// ЗАЩИЩЕННЫЙ КОД - отключаем вывод ошибок
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Отправляем браузеру правильную кодировку
header('Content-Type: text/html; charset=UTF-8');

// Функция для безопасного вывода
function h(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// CSRF-функции
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Функция для генерации логина
function generateLogin($full_name) {
    $clean = preg_replace('/[^a-zA-Z]/', '', $full_name);
    if (empty($clean)) $clean = 'user';
    $login = substr($clean, 0, 5) . rand(100, 999);
    return strtolower($login);
}

// Функция для генерации пароля
function generatePassword() {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $password = '';
    for ($i = 0; $i < 8; $i++) {
        $password .= $chars[rand(0, strlen($chars) - 1)];
    }
    return $password;
}

// Подключение к БД
$db = new PDO('mysql:host=localhost;dbname=u82463;charset=utf8', 'u82463', '3694173');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

session_start();

// ==================== GET-ЗАПРОС ====================
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $messages = array();
    
    // Генерируем CSRF-токен
    $csrf_token = generateCsrfToken();

    // Проверяем куку успешного сохранения
    if (!empty($_COOKIE['save'])) {
        setcookie('save', '', 100000);
        setcookie('generated_login', '', 100000);
        setcookie('generated_pass', '', 100000);
        $messages[] = '<div class="success">Спасибо, результаты сохранены.</div>';
        
        if (!empty($_COOKIE['generated_login']) && !empty($_COOKIE['generated_pass'])) {
            // ЗАЩИЩЕННЫЙ КОД - экранирование вывода
            $messages[] = sprintf(
                '<div class="success">Вы можете <a href="login.php">войти</a> с логином <strong>%s</strong> и паролем <strong>%s</strong> для изменения данных.</div>',
                h($_COOKIE['generated_login']),
                h($_COOKIE['generated_pass'])
            );
        }
    }

    // Собираем ошибки из кук
    $errors = array();
    $errors['full_name'] = !empty($_COOKIE['full_name_error']);
    $errors['phone'] = !empty($_COOKIE['phone_error']);
    $errors['email'] = !empty($_COOKIE['email_error']);
    $errors['birth_date'] = !empty($_COOKIE['birth_date_error']);
    $errors['gender'] = !empty($_COOKIE['gender_error']);
    $errors['bio'] = !empty($_COOKIE['bio_error']);
    $errors['agreed'] = !empty($_COOKIE['agreed_error']);

    // Выдаем сообщения об ошибках (ЗАЩИЩЕННЫЙ КОД)
    if ($errors['full_name']) {
        setcookie('full_name_error', '', 100000);
        $messages[] = '<div class="error">Заполните ФИО (только буквы, пробелы и дефисы).</div>';
    }
    if ($errors['phone']) {
        setcookie('phone_error', '', 100000);
        $messages[] = '<div class="error">Заполните телефон (цифры, +, -, пробелы, скобки).</div>';
    }
    if ($errors['email']) {
        setcookie('email_error', '', 100000);
        $messages[] = '<div class="error">Заполните email (пример: name@domain.ru).</div>';
    }
    if ($errors['birth_date']) {
        setcookie('birth_date_error', '', 100000);
        $messages[] = '<div class="error">Заполните дату рождения.</div>';
    }
    if ($errors['gender']) {
        setcookie('gender_error', '', 100000);
        $messages[] = '<div class="error">Выберите пол.</div>';
    }
    if ($errors['bio']) {
        setcookie('bio_error', '', 100000);
        $messages[] = '<div class="error">Заполните биографию.</div>';
    }
    if ($errors['agreed']) {
        setcookie('agreed_error', '', 100000);
        $messages[] = '<div class="error">Необходимо согласие с контрактом.</div>';
    }

    // Получаем сохраненные значения из кук (ЗАЩИЩЕННЫЙ КОД)
    $values = array();
    $values['full_name'] = empty($_COOKIE['full_name_value']) ? '' : h($_COOKIE['full_name_value']);
    $values['phone'] = empty($_COOKIE['phone_value']) ? '' : h($_COOKIE['phone_value']);
    $values['email'] = empty($_COOKIE['email_value']) ? '' : h($_COOKIE['email_value']);
    $values['birth_date'] = empty($_COOKIE['birth_date_value']) ? '' : h($_COOKIE['birth_date_value']);
    $values['gender'] = empty($_COOKIE['gender_value']) ? '' : h($_COOKIE['gender_value']);
    $values['bio'] = empty($_COOKIE['bio_value']) ? '' : h($_COOKIE['bio_value']);
    $values['agreed'] = empty($_COOKIE['agreed_value']) ? '' : h($_COOKIE['agreed_value']);

    // Если пользователь авторизован - загружаем его данные из БД
    if (empty($errors) && !empty($_COOKIE[session_name()]) && !empty($_SESSION['login'])) {
        // ЗАЩИЩЕННЫЙ КОД - подготовленный запрос
        $stmt = $db->prepare("SELECT * FROM lab5_users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $values['full_name'] = h($user['full_name']);
            $values['phone'] = h($user['phone']);
            $values['email'] = h($user['email']);
            $values['birth_date'] = h($user['birth_date']);
            $values['gender'] = h($user['gender']);
            $values['bio'] = h($user['bio']);
            $values['agreed'] = $user['agreed_to_terms'];
        }
        $messages[] = sprintf('<div class="success">Вход с логином %s, uid %d</div>', h($_SESSION['login']), $_SESSION['user_id']);
    }

    // Подключаем форму
    include('form.php');
}

// ==================== POST-ЗАПРОС ====================
else {
    // ЗАЩИЩЕННЫЙ КОД - проверка CSRF-токена
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        die('CSRF атака обнаружена!');
    }
    
    // Получаем данные из формы
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $birth_date = $_POST['birth_date'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $bio = trim($_POST['bio'] ?? '');
    $agreed = isset($_POST['agreed_to_terms']) ? 1 : 0;

    $errors = FALSE;

    // Сохраняем значения в куки на месяц (ЗАЩИЩЕННЫЙ КОД)
    setcookie('full_name_value', $full_name, time() + 30 * 24 * 60 * 60);
    setcookie('phone_value', $phone, time() + 30 * 24 * 60 * 60);
    setcookie('email_value', $email, time() + 30 * 24 * 60 * 60);
    setcookie('birth_date_value', $birth_date, time() + 30 * 24 * 60 * 60);
    setcookie('gender_value', $gender, time() + 30 * 24 * 60 * 60);
    setcookie('bio_value', $bio, time() + 30 * 24 * 60 * 60);
    setcookie('agreed_value', $agreed, time() + 30 * 24 * 60 * 60);

    // Валидация ФИО
    if (empty($full_name)) {
        setcookie('full_name_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (strlen($full_name) > 150) {
        setcookie('full_name_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $full_name)) {
        setcookie('full_name_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('full_name_error', '', 100000);
    }

    // Валидация телефона
    if (empty($phone)) {
        setcookie('phone_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (!preg_match('/^[0-9\-\+\s\(\)]+$/', $phone)) {
        setcookie('phone_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('phone_error', '', 100000);
    }

    // Валидация email
    if (empty($email)) {
        setcookie('email_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setcookie('email_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('email_error', '', 100000);
    }

    // Валидация даты рождения
    if (empty($birth_date)) {
        setcookie('birth_date_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth_date)) {
        setcookie('birth_date_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('birth_date_error', '', 100000);
    }

    // Валидация пола
    if (empty($gender)) {
        setcookie('gender_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } elseif (!in_array($gender, ['male', 'female'])) {
        setcookie('gender_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('gender_error', '', 100000);
    }

    // Валидация биографии
    if (empty($bio)) {
        setcookie('bio_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('bio_error', '', 100000);
    }

    // Валидация согласия
    if (!$agreed) {
        setcookie('agreed_error', '1', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        setcookie('agreed_error', '', 100000);
    }

    if ($errors) {
        header('Location: index.php');
        exit();
    } else {
        // Удаляем куки с ошибками
        setcookie('full_name_error', '', 100000);
        setcookie('phone_error', '', 100000);
        setcookie('email_error', '', 100000);
        setcookie('birth_date_error', '', 100000);
        setcookie('gender_error', '', 100000);
        setcookie('bio_error', '', 100000);
        setcookie('agreed_error', '', 100000);
    }

    // Проверяем, авторизован ли пользователь
    if (!empty($_COOKIE[session_name()]) && !empty($_SESSION['login'])) {
        // ЗАЩИЩЕННЫЙ КОД - подготовленный запрос UPDATE
        $stmt = $db->prepare("UPDATE lab5_users SET full_name = ?, phone = ?, email = ?, birth_date = ?, gender = ?, bio = ?, agreed_to_terms = ? WHERE id = ?");
        $stmt->execute([$full_name, $phone, $email, $birth_date, $gender, $bio, $agreed, $_SESSION['user_id']]);
    } else {
        // Генерируем уникальный логин и пароль
        $login = generateLogin($full_name);
        $pass = generatePassword();
        $pass_hash = md5($pass);
        
        // ЗАЩИЩЕННЫЙ КОД - подготовленный запрос SELECT
        $stmt = $db->prepare("SELECT COUNT(*) FROM lab5_users WHERE login = ?");
        $stmt->execute([$login]);
        if ($stmt->fetchColumn() > 0) {
            $login .= rand(10, 99);
        }
        
        // ЗАЩИЩЕННЫЙ КОД - подготовленный запрос INSERT
        $stmt = $db->prepare("INSERT INTO lab5_users (full_name, phone, email, birth_date, gender, bio, agreed_to_terms, login, password_hash) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$full_name, $phone, $email, $birth_date, $gender, $bio, $agreed, $login, $pass_hash]);
        
        // Сохраняем логин и пароль в куки
        setcookie('generated_login', $login, time() + 60);
        setcookie('generated_pass', $pass, time() + 60);
    }

    // Сохраняем куку с признаком успешного сохранения
    setcookie('save', '1');

    // Делаем перенаправление
    header('Location: ./');
}
?>