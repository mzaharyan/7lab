<?php
/**
 * Лабораторная работа №6
 * Страница администратора с HTTP-авторизацией
 */

// Подключение к БД
$db = new PDO('mysql:host=localhost;dbname=u82463;charset=utf8', 'u82463', '3694173');

// ========== HTTP-АВТОРИЗАЦИЯ ==========
// Проверяем, отправил ли браузер логин и пароль
if (empty($_SERVER['PHP_AUTH_USER']) || empty($_SERVER['PHP_AUTH_PW'])) {
    // Если нет - требуем авторизацию
    header('HTTP/1.1 401 Unauthorized');
    header('WWW-Authenticate: Basic realm="Admin Panel"');
    print('<h1>401 Требуется авторизация</h1>');
    exit();
}

// Проверяем логин и пароль в базе данных
$login = $_SERVER['PHP_AUTH_USER'];
$password_hash = md5($_SERVER['PHP_AUTH_PW']);

$stmt = $db->prepare("SELECT * FROM admin WHERE login = ? AND password_hash = ?");
$stmt->execute([$login, $password_hash]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    // Неверный логин или пароль - снова требуем авторизацию
    header('HTTP/1.1 401 Unauthorized');
    header('WWW-Authenticate: Basic realm="Admin Panel"');
    print('<h1>401 Неверный логин или пароль</h1>');
    exit();
}

// ========== ОБРАБОТКА ДЕЙСТВИЙ АДМИНИСТРАТОРА ==========

// Удаление пользователя
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // Сначала удаляем связи с языками
    $stmt = $db->prepare("DELETE FROM user_languages WHERE user_id = ?");
    $stmt->execute([$id]);
    
    // Потом удаляем пользователя
    $stmt = $db->prepare("DELETE FROM lab5_users WHERE id = ?");
    $stmt->execute([$id]);
    
    header('Location: admin.php?success=deleted');
    exit();
}

// Редактирование пользователя (если отправлена форма)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_id'])) {
    $edit_id = (int)$_POST['edit_id'];
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $birth_date = $_POST['birth_date'];
    $gender = $_POST['gender'];
    $bio = trim($_POST['bio']);
    
    // Обновляем данные
    $stmt = $db->prepare("UPDATE lab5_users SET 
        full_name = ?, phone = ?, email = ?, birth_date = ?, gender = ?, bio = ? 
        WHERE id = ?");
    $stmt->execute([$full_name, $phone, $email, $birth_date, $gender, $bio, $edit_id]);
    
    header('Location: admin.php?success=edited');
    exit();
}

// ========== ПОЛУЧАЕМ ДАННЫЕ ДЛЯ ОТОБРАЖЕНИЯ ==========

// Получаем всех пользователей из таблицы lab5_users
$users = $db->query("SELECT * FROM lab5_users ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// Получаем статистику по языкам
$lang_stats = $db->query("
    SELECT l.name, COUNT(ul.language_id) as count 
    FROM user_languages ul 
    JOIN languages l ON ul.language_id = l.id 
    GROUP BY ul.language_id 
    ORDER BY count DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Общее количество пользователей
$total_users = $db->query("SELECT COUNT(*) FROM lab5_users")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Панель администратора</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            background: #f8f0f2;
            font-family: 'Segoe UI', Arial, sans-serif;
            padding: 30px 20px;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 28px;
            padding: 30px;
            box-shadow: 0 12px 28px rgba(180,100,120,0.15);
        }
        h1 {
            color: #8f5a6b;
            border-bottom: 2px solid #eed5dd;
            padding-bottom: 15px;
            margin-bottom: 25px;
        }
        h2 {
            color: #9d6b7a;
            margin: 30px 0 20px 0;
            font-size: 1.5rem;
        }
        
        /* Сообщения */
        .success {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        
        /* Таблица */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        th, td {
            border: 1px solid #f3d7df;
            padding: 12px;
            text-align: left;
        }
        th {
            background: #fcf2f6;
            color: #8f5a6b;
            font-weight: 600;
        }
        tr:hover {
            background: #fefafc;
        }
        
        /* Кнопки */
        .btn {
            display: inline-block;
            padding: 5px 12px;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            font-size: 0.85rem;
            text-decoration: none;
        }
        .btn-edit {
            background: #d8a7b9;
            color: white;
        }
        .btn-delete {
            background: #ff6b6b;
            color: white;
        }
        .btn-save {
            background: #4CAF50;
            color: white;
            padding: 8px 16px;
        }
        .btn-cancel {
            background: #ccc;
            color: #333;
            padding: 8px 16px;
        }
        
        /* Форма редактирования */
        .edit-form {
            background: #fcf2f6;
            padding: 20px;
            border-radius: 20px;
            margin: 20px 0;
        }
        .edit-form input, .edit-form textarea, .edit-form select {
            width: 100%;
            padding: 8px;
            margin: 8px 0;
            border: 1px solid #f3d7df;
            border-radius: 10px;
            box-sizing: border-box;
        }
        .edit-form button {
            margin-top: 10px;
        }
        
        /* Статистика */
        .stats {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }
        .stat-card {
            background: #fcf2f6;
            padding: 15px 25px;
            border-radius: 20px;
            text-align: center;
        }
        .stat-card h3 {
            color: #8f5a6b;
            margin-bottom: 10px;
        }
        .stat-card .number {
            font-size: 2rem;
            font-weight: bold;
            color: #d8a7b9;
        }
        
        .lang-list {
            list-style: none;
        }
        .lang-list li {
            padding: 5px 0;
            border-bottom: 1px solid #f3d7df;
        }
        
        .footer {
            margin-top: 30px;
            text-align: center;
            color: #7b5868;
        }
    </style>
</head>
<body>
<div class="container">
    <h1>👑 Панель администратора</h1>
    
    <!-- Сообщения об успехе -->
    <?php if (isset($_GET['success'])): ?>
        <?php if ($_GET['success'] == 'deleted'): ?>
            <div class="success">✅ Пользователь успешно удален</div>
        <?php elseif ($_GET['success'] == 'edited'): ?>
            <div class="success">✅ Данные пользователя обновлены</div>
        <?php endif; ?>
    <?php endif; ?>
    
    <!-- ===== СТАТИСТИКА ===== -->
    <h2>📊 Статистика</h2>
    <div class="stats">
        <div class="stat-card">
            <h3>Всего пользователей</h3>
            <div class="number"><?php echo $total_users; ?></div>
        </div>
        <div class="stat-card">
            <h3>Всего языков</h3>
            <div class="number"><?php echo count($lang_stats); ?></div>
        </div>
    </div>
    
    <!-- ===== СТАТИСТИКА ПО ЯЗЫКАМ ===== -->
    <h2>💻 Статистика по языкам программирования</h2>
    <ul class="lang-list">
        <?php foreach ($lang_stats as $lang): ?>
            <li>
                <strong><?php echo htmlspecialchars($lang['name']); ?></strong> — 
                любят <?php echo $lang['count']; ?> пользователей
                (<?php echo $total_users > 0 ? round($lang['count'] / $total_users * 100, 1) : 0; ?>%)
            </li>
        <?php endforeach; ?>
    </ul>
    
    <!-- ===== ТАБЛИЦА ПОЛЬЗОВАТЕЛЕЙ ===== -->
    <h2>📋 Все пользователи</h2>
    
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>ФИО</th>
                <th>Телефон</th>
                <th>Email</th>
                <th>Дата рождения</th>
                <th>Пол</th>
                <th>Биография</th>
                <th>Логин</th>
                <th>Дата регистрации</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $user): ?>
            <tr>
                <td><?php echo $user['id']; ?></td>
                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                <td><?php echo htmlspecialchars($user['phone']); ?></td>
                <td><?php echo htmlspecialchars($user['email']); ?></td>
                <td><?php echo $user['birth_date']; ?></td>
                <td><?php echo $user['gender'] == 'male' ? 'Мужской' : 'Женский'; ?></td>
                <td><?php echo htmlspecialchars(substr($user['bio'], 0, 50)) . (strlen($user['bio']) > 50 ? '...' : ''); ?></td>
                <td><?php echo htmlspecialchars($user['login']); ?></td>
                <td><?php echo $user['created_at']; ?></td>
                <td>
                    <button class="btn btn-edit" onclick="showEditForm(<?php echo $user['id']; ?>)">✏️ Редактировать</button>
                    <a href="?delete=<?php echo $user['id']; ?>" 
                       class="btn btn-delete" 
                       onclick="return confirm('Удалить пользователя <?php echo htmlspecialchars($user['full_name']); ?>?')">🗑️ Удалить</a>
                </td>
            </tr>
            
            <!-- Скрытая форма редактирования для каждого пользователя -->
            <tr id="edit-form-<?php echo $user['id']; ?>" style="display: none;">
                <td colspan="10">
                    <div class="edit-form">
                        <h3>Редактирование пользователя #<?php echo $user['id']; ?></h3>
                        <form method="POST">
                            <input type="hidden" name="edit_id" value="<?php echo $user['id']; ?>">
                            <label>ФИО:</label>
                            <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                            
                            <label>Телефон:</label>
                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                            
                            <label>Email:</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                            
                            <label>Дата рождения:</label>
                            <input type="date" name="birth_date" value="<?php echo $user['birth_date']; ?>" required>
                            
                            <label>Пол:</label>
                            <select name="gender">
                                <option value="male" <?php echo $user['gender'] == 'male' ? 'selected' : ''; ?>>Мужской</option>
                                <option value="female" <?php echo $user['gender'] == 'female' ? 'selected' : ''; ?>>Женский</option>
                            </select>
                            
                            <label>Биография:</label>
                            <textarea name="bio" rows="3"><?php echo htmlspecialchars($user['bio']); ?></textarea>
                            
                            <button type="submit" class="btn btn-save">💾 Сохранить</button>
                            <button type="button" class="btn btn-cancel" onclick="hideEditForm(<?php echo $user['id']; ?>)">❌ Отмена</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            
            <?php if (empty($users)): ?>
            <tr>
                <td colspan="10" style="text-align: center;">Нет зарегистрированных пользователей</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <div class="footer">
        <a href="admin.php">🔄 Обновить страницу</a>
    </div>
</div>

<script>
function showEditForm(id) {
    document.getElementById('edit-form-' + id).style.display = 'table-row';
}

function hideEditForm(id) {
    document.getElementById('edit-form-' + id).style.display = 'none';
}
</script>

</body>
</html>