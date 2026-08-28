<?php
/**
 * includes/header.php
 * Expects (optional) variables set before include:
 *   $full_nav  bool  - show the full home-page nav links + auth-aware buttons. Default false.
 */
$full_nav = $full_nav ?? false;
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
?>
<header class="navbar">
  <a href="index.php" class="logo">
    <span class="logo-box"></span>
    <span class="logo-text">Wayfare</span>
  </a>

  <nav class="nav-links">
    <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a>
    <a href="events.php" class="<?= $currentPage === 'events.php' ? 'active' : '' ?>">Events</a>
    <a href="attractions.php" class="<?= $currentPage === 'attractions.php' || $currentPage === 'attraction-details.php' ? 'active' : '' ?>">Attractions</a>
    <a href="guides.php" class="<?= $currentPage === 'guides.php' ? 'active' : '' ?>">Tour Guides</a>
    <?php if ($full_nav): ?>
      <a href="#deals">Deals</a>
      <a href="#routes">Routes</a>
      <a href="#faq">FAQs</a>
    <?php endif; ?>
  </nav>

  <div class="nav-buttons">
    <a class="link-btn partner-nav-link" href="partner.php">Become a Partner</a>
    <?php if (is_logged_in()): ?>
      <a class="link-btn bookings-nav-link <?= $currentPage === 'my_bookings.php' ? 'active' : '' ?>" href="my_bookings.php">
        <span class="nav-user-indicator"></span>My Bookings
      </a>
      <a class="btn-signout" href="logout.php" title="Sign out of your account">Sign out</a>
    <?php else: ?>
      <a class="link-btn signin-nav-link <?= $currentPage === 'signin.php' ? 'active' : '' ?>" href="signin.php">Sign in</a>
    <?php endif; ?>
    <a class="btn nav-cta-btn" href="index.php#search-form">Book a Ticket</a>
  </div>
</header>
