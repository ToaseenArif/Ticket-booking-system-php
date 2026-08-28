<?php
require_once __DIR__ . '/../config.php';

try {
    $cols = array_column($pdo->query('DESCRIBE users')->fetchAll(), 'Field');
    if (!in_array('role', $cols)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('user', 'admin') NOT NULL DEFAULT 'user' AFTER email");
        echo "Added role column successfully.\n";
    } else {
        echo "Role column already exists.\n";
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $stmt->execute(['email' => 'admin@wayfare.pk']);
    $admin = $stmt->fetch();
    $hash = password_hash('admin123', PASSWORD_DEFAULT);

    if ($admin) {
        $up = $pdo->prepare("UPDATE users SET role = 'admin', password_hash = :hash WHERE email = :email");
        $up->execute(['hash' => $hash, 'email' => 'admin@wayfare.pk']);
        echo "Updated existing admin user.\n";
    } else {
        $ins = $pdo->prepare("INSERT INTO users (name, email, role, password_hash) VALUES (:name, :email, 'admin', :hash)");
        $ins->execute(['name' => 'Wayfare Administrator', 'email' => 'admin@wayfare.pk', 'hash' => $hash]);
        echo "Created default admin user (admin@wayfare.pk / admin123).\n";
    }
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
}
