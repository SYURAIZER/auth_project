<?php
session_start();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Заметки</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="admin-page">
    <div class="bg-animation"><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>📝 Мои заметки</h1>
                <p class="admin-subtitle">Данные подгружаются из API</p>
            </div>
            <div class="admin-header-actions">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="dashboard.php" class="btn-small btn-gray">← В кабинет</a>
                <?php else: ?>
                    <a href="login.php" class="btn-small btn-blue">Войти</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Сетка для карточек -->
        <div id="notesGrid" class="notes-grid">
            <p style="text-align:center; width:100%; color:#64748b;">Загрузка заметок...</p>
        </div>
    </div>

    <script>
        fetch('api/notes.php')
            .then(response => response.json())
            .then(data => {
                const grid = document.getElementById('notesGrid');
                grid.innerHTML = ''; // Очищаем "Загрузку"

                if (data.length === 0) {
                    grid.innerHTML = '<p style="text-align:center; width:100%;">Заметок пока нет.</p>';
                    return;
                }

                data.forEach(note => {
                    const card = document.createElement('div');
                    card.className = 'note-card';
                    card.innerHTML = `
                        <div class="note-header">
                            <h3 class="note-title">${note.title_user}</h3>
                            <span class="note-date">📅 ${note.formatted_date}</span>
                        </div>
                        <div class="note-content">${note.content}</div>
                    `;
                    grid.appendChild(card);
                });
            })
            .catch(err => {
                document.getElementById('notesGrid').innerHTML = '<p style="color:red; text-align:center;">Ошибка загрузки данных</p>';
            });
    </script>
</body>
</html>