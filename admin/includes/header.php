<?php
/**
 * admin/includes/header.php
 * Admin Master Header & Topbar
 */

require_once __DIR__ . '/auth.php';
require_admin();

$page_title = $page_title ?? 'Admin Dashboard';
$page_subtitle = $page_subtitle ?? 'Manage system operations and inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?> — Wayfare Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="admin.css">
</head>
<body class="admin-body">

<div class="admin-wrapper">
  <?php include __DIR__ . '/sidebar.php'; ?>

  <div class="admin-main">
    <header class="admin-topbar">
      <div class="admin-page-title">
        <h1><?= h($page_title) ?></h1>
        <span><?= h($page_subtitle) ?></span>
      </div>

      <div class="admin-topbar-actions">
        <a href="../index.php" target="_blank" class="btn-view-site">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
          Live Customer Site
        </a>
      </div>
    </header>

    <main class="admin-content">
