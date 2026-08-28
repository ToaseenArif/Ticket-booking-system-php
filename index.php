<?php
require_once __DIR__ . '/config.php';

$newsletter_message = '';
$newsletter_error   = '';

// Handle newsletter subscription (MySQL insert + Symfony Mailer)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['newsletter_email'])) {
    $email = trim($_POST['newsletter_email']);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $newsletter_error = 'Please enter a valid email address.';
    } else {
        // Check if subscriber already exists
        $checkStmt = $pdo->prepare('SELECT id FROM newsletter_subscribers WHERE email = :email');
        $checkStmt->execute(['email' => $email]);
        $existing = $checkStmt->fetch();

        if ($existing) {
            $newsletter_message = 'You are already subscribed to the Wayfare newsletter with ' . h($email) . '!';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO newsletter_subscribers (email) VALUES (:email)'
            );
            $stmt->execute(['email' => $email]);

            // Send confirmation email
            require_once __DIR__ . '/includes/mailer.php';
            $mailRes = sendNewsletterConfirmation($email);

            if ($mailRes['success']) {
                $newsletter_message = 'Thanks for subscribing! A confirmation email has been sent to ' . h($email) . '.';
            } else {
                $newsletter_message = 'Thanks for subscribing! (We were unable to send the confirmation email right now, but your subscription is active).';
            }
        }
    }
}

$full_nav = true;
$page_title = 'Wayfare — Book Bus, Train, Flight & Event Tickets';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<!-- HERO + SEARCH FORM -->
<section class="hero" id="book">
  <?php if (is_logged_in()): ?>
  <div class="user-welcome-bar">
    <div class="welcome-left">
      <span class="welcome-badge">Logged In</span>
      <h2 class="welcome-title">Hi, <span><?= h($_SESSION['user_name']) ?></span> </h2>
      <p class="welcome-sub">Welcome back! Search available routes below or view your confirmed tickets.</p>
    </div>
    <div class="welcome-actions">
      <a href="my_bookings.php" class="btn-welcome-bookings"> My Bookings</a>
      <a href="logout.php" class="btn-welcome-signout">Sign out</a>
    </div>
  </div>
  <?php endif; ?>

  <div class="ticket-card">
    <div class="ticket-left">
      <p class="eyebrow">Bus · Train · Flight · Events · Attractions · Guides</p>
      <h1>Book your next <span>journey</span> in minutes.</h1>
      <p class="hero-text">Compare fares, explore tourist sights, hire local tour guides, and get instant e-tickets.</p>
      <div class="hero-stats">
        <div><strong>2.4M+</strong><span>Tickets booked</span></div>
        <div><strong>180+</strong><span>Cities covered</span></div>
        <div><strong>4.8★</strong><span>Average rating</span></div>
      </div>
    </div>

    <div class="ticket-right">
      <p class="stub-label">Search &amp; Explore</p>
      <div class="tabs" id="tabs">
        <div class="tab active" data-tab="bus">Bus</div>
        <div class="tab" data-tab="train">Train</div>
        <div class="tab" data-tab="flight">Flight</div>
        <div class="tab" data-tab="event">Events</div>
        <div class="tab" data-tab="attraction">Attractions</div>
        <div class="tab" data-tab="guide">Tour Guides</div>
      </div>
      <form id="search-form" action="results.php" method="get">
        <input type="hidden" name="type" id="search-type" value="bus">
        <div class="field" id="field-from"><label for="from" id="label-from">From</label><input type="text" name="from" id="from" value="Lahore" required></div>
        <div class="field" id="field-to"><label for="to" id="label-to">To</label><input type="text" name="to" id="to" value="Islamabad" required></div>
        <div class="field" id="field-date"><label for="depart" id="label-date">Departure date</label><input type="date" name="date" id="depart"></div>
        <div class="field" id="field-passengers">
          <label for="passengers" id="label-passengers">Passengers</label>
          <select id="passengers" name="passengers">
            <option>1 passenger</option>
            <option>2 passengers</option>
            <option>3 passengers</option>
            <option>4+ passengers</option>
          </select>
        </div>
        <button type="submit" class="search-btn" id="search-submit-btn">Search available tickets</button>
      </form>
    </div>
  </div>
</section>

<!-- TRUST BAR -->
<section class="trust-bar">
  <div class="trust-item"><strong>Best price</strong><span>Guarantee on every route</span></div>
  <div class="trust-item"><strong>Instant</strong><span>E-tickets, no printing</span></div>
  <div class="trust-item"><strong>Secure</strong><span>Encrypted payments</span></div>
  <div class="trust-item"><strong>24/7</strong><span>Human support</span></div>
</section>

<!-- DEALS & PROMOTIONS -->
<section class="section" id="deals">
  <div class="section-head">
    <p class="eyebrow">Limited time</p>
    <h2>Deals &amp; promotions</h2>
  </div>

  <div class="deals-slider">
    <button class="deal-arrow prev" id="deal-prev" aria-label="Previous deal">‹</button>

    <div class="deals-viewport">
      <div class="deals-track" id="deals-track">
        <div class="deal-slide">
          <div class="deal-image deal-1">
            <img src="buss.jpg" alt="Weekend bus getaway deal">
            <span class="deal-badge">Save 20%</span>
          </div>
          <div class="deal-info">
            <span class="deal-tag">Bus Special Offer</span>
            <h3>Weekend bus getaways</h3>
            <p>20% off return fares booked 3 days ahead across all luxury intercity bus routes.</p>
            <a href="#search-form" class="btn btn-sm">Claim Deal &rarr;</a>
          </div>
        </div>
        <div class="deal-slide">
          <div class="deal-image deal-2">
            <img src="images.jpg" alt="First train ride discount">
            <span class="deal-badge">Flat Rs 500 off</span>
          </div>
          <div class="deal-info">
            <span class="deal-tag">Train Welcome Perk</span>
            <h3>First train ride discount</h3>
            <p>New users save Rs 500 on their first Pakistan Railways Green Line &amp; Business bookings.</p>
            <a href="#search-form" class="btn btn-sm">Claim Deal &rarr;</a>
          </div>
        </div>
        <div class="deal-slide">
          <div class="deal-image deal-3">
            <img src="plane.jpg" alt="Early bird flight fares">
            <span class="deal-badge">Early bird</span>
          </div>
          <div class="deal-info">
            <span class="deal-tag">Domestic Air Travel</span>
            <h3>Flight fares from Rs 9,999</h3>
            <p>Book 2 weeks early and lock in the lowest nationwide air fares across PIA, Airblue &amp; Serene.</p>
            <a href="#search-form" class="btn btn-sm">Claim Deal &rarr;</a>
          </div>
        </div>
      </div>
    </div>

    <button class="deal-arrow next" id="deal-next" aria-label="Next deal">›</button>
  </div>

  <div class="deal-dots" id="deal-dots">
    <span class="deal-dot active" data-slide="0"></span>
    <span class="deal-dot" data-slide="1"></span>
    <span class="deal-dot" data-slide="2"></span>
  </div>
</section>

<!-- HOW IT WORKS -->
<section class="section" id="how">
  <div class="section-head">
    <p class="eyebrow">The process</p>
    <h2>Three steps to your seat</h2>
  </div>
  <div class="grid-3">
    <div class="card"><div class="step-number">01</div><h3>Search your route</h3><p>Tell us where and when you're headed.</p></div>
    <div class="card"><div class="step-number">02</div><h3>Pick your seat</h3><p>Compare fares and amenities side by side.</p></div>
    <div class="card"><div class="step-number">03</div><h3>Board with your e-ticket</h3><p>Pay securely, get a QR ticket instantly.</p></div>
  </div>
</section>

<!-- POPULAR ROUTES (pulled live from MySQL) -->
<section class="section" id="routes">
  <div class="section-head">
    <p class="eyebrow">Trending now</p>
    <h2>Popular routes this week</h2>
  </div>
  <div class="grid-3">
    <?php
    // Show one example row per ticket type as a "trending" teaser
    $popular = $pdo->query(
        "SELECT r.* FROM routes r
         INNER JOIN (
           SELECT type, MIN(id) AS min_id FROM routes WHERE from_city != 'Generic' GROUP BY type
         ) f ON f.type = r.type AND f.min_id = r.id"
    )->fetchAll();
    foreach ($popular as $route):
        $label = ucfirst($route['type']);
    ?>
    <div class="card route-card">
      <div class="route-top"><span class="route-tag"><?= h($label) ?></span><strong>Rs <?= number_format($route['price']) ?></strong></div>
      <div class="route-path"><?= h($route['from_city']) ?> → <?= h($route['to_city']) ?></div>
      <div class="route-meta"><?= h($route['duration']) ?> · Departs <?= h($route['departs']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- WHY CHOOSE US -->
<section class="section why-section" id="why">
  <div class="section-head">
    <p class="eyebrow">Why choose Wayfare</p>
    <h2>Built for people who travel often</h2>
  </div>
  <div class="grid-3">
    <div class="card why-card"><span class="why-tag">Fare</span><h3>Best price guarantee</h3><p>Cheaper elsewhere? We refund the difference.</p></div>
    <div class="card why-card"><span class="why-tag">Delivery</span><h3>Instant e-tickets</h3><p>QR tickets land in your inbox right away.</p></div>
    <div class="card why-card"><span class="why-tag">Support</span><h3>Help anytime</h3><p>A real person is reachable 24 hours a day.</p></div>
  </div>
</section>

<!-- FAQ -->
<section class="section" id="faq">
  <div class="section-head">
    <p class="eyebrow">Before you book</p>
    <h2>Frequently asked questions</h2>
  </div>
  <div class="faq-list">
    <div class="faq-item open">
      <button class="faq-question"><span>Can I cancel or reschedule my ticket?</span><span class="faq-icon"></span></button>
      <div class="faq-answer"><p>Yes, most fares can be cancelled free up to 6 hours before departure.</p></div>
    </div>
    <div class="faq-item">
      <button class="faq-question"><span>How long does a refund take?</span><span class="faq-icon"></span></button>
      <div class="faq-answer"><p>Refunds arrive within 3–5 business days. Wallet refunds are usually instant.</p></div>
    </div>
    <div class="faq-item">
      <button class="faq-question"><span>Do I need to print my ticket?</span><span class="faq-icon"></span></button>
      <div class="faq-answer"><p>No, your QR e-ticket works straight from your phone.</p></div>
    </div>
    <div class="faq-item">
      <button class="faq-question"><span>What payment methods are accepted?</span><span class="faq-icon"></span></button>
      <div class="faq-answer"><p>Debit/credit cards, mobile wallets, and bank transfers.</p></div>
    </div>
  </div>
</section>

<!-- NEWSLETTER (saved to MySQL) -->
<section class="newsletter">
  <div>
    <h2>Get fare drops in your inbox</h2>
    <p>Subscribe for weekly deals. No spam, unsubscribe anytime.</p>
    <?php if ($newsletter_message): ?><p style="color:seagreen;font-weight:600;"><?= $newsletter_message ?></p><?php endif; ?>
    <?php if ($newsletter_error): ?><p style="color:firebrick;font-weight:600;"><?= h($newsletter_error) ?></p><?php endif; ?>
  </div>
  <form id="newsletter-form" class="newsletter-form" method="post" action="index.php#faq">
    <input type="email" name="newsletter_email" id="newsletter-email" placeholder="Enter your email address">
    <button type="submit" class="btn">Subscribe</button>
  </form>
</section>

<!-- CTA BANNER -->
<div class="cta-banner">
  <div>
    <h2>Your next trip is one search away.</h2>
    <p>Join 2.4 million travellers who book smarter with Wayfare.</p>
  </div>
  <a href="#book" class="btn">Start booking</a>
</div>

<?php include __DIR__ . '/includes/footer_full.php'; ?>

<script src="script.js"></script>
</body>
</html>
