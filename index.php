<?php
require_once __DIR__ . '/config.php';

/**
 * Lightweight SMTP mailer — no external libraries needed.
 * Supports STARTTLS (Hostinger port 587).
 */
function lm_smtp_send(string $to, string $subject, string $htmlBody): bool {
    $host     = SMTP_HOST;
    $port     = SMTP_PORT;
    $user     = SMTP_USER;
    $pass     = SMTP_PASS;
    $from     = SMTP_FROM;
    $fromName = SMTP_FROM_NAME;
    $localHost = $_SERVER['HTTP_HOST'] ?? 'lmmedavakkam.in';

    // Open TCP connection
    $socket = @fsockopen($host, $port, $errno, $errstr, 15);
    if (!$socket) return false;

    // Read one SMTP response (handles multi-line responses)
    $read = function() use ($socket): string {
        $out = '';
        while ($line = fgets($socket, 512)) {
            $out .= $line;
            if ($line[3] === ' ') break; // last line of response
        }
        return $out;
    };

    // Send SMTP command
    $cmd = function(string $c) use ($socket): void {
        fputs($socket, $c . "\r\n");
    };

    $read();                              // 220 greeting
    $cmd("EHLO $localHost");
    $read();
    $cmd("STARTTLS");
    $read();                              // 220 go ahead

    // Upgrade to TLS
    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT)) {
        // fallback to any TLS
        stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
    }

    $cmd("EHLO $localHost");  $read();
    $cmd("AUTH LOGIN");        $read();
    $cmd(base64_encode($user)); $read();
    $cmd(base64_encode($pass)); $read();   // 235 authenticated

    $cmd("MAIL FROM: <$from>"); $read();
    $cmd("RCPT TO: <$to>");    $read();
    $cmd("DATA");               $read();   // 354 start input

    // Build RFC-compliant message
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $msgId = '<' . time() . '.' . md5($to) . '@lmmedavakkam.in>';
    $msg  = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\n";
    $msg .= "To: $to\r\n";
    $msg .= "Subject: $encodedSubject\r\n";
    $msg .= "Message-ID: $msgId\r\n";
    $msg .= "Date: " . date('r') . "\r\n";
    $msg .= "MIME-Version: 1.0\r\n";
    $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
    $msg .= "Content-Transfer-Encoding: base64\r\n";
    $msg .= "\r\n";
    $msg .= chunk_split(base64_encode($htmlBody));
    $msg .= "\r\n.";     // end DATA

    $cmd($msg);
    $response = $read();  // 250 OK

    $cmd("QUIT");
    fclose($socket);

    return str_starts_with(trim($response), '250');
}

// ── Build HTML email body ─────────────────────────────
function lm_build_email(array $d): string {
    $rows = [
        ['👤 Parent Name',   $d['parentName']],
        ['🧒 Child Name',    $d['childName']],
        ['📞 Mobile',        $d['mobile']],
        ['✉️ Email',         $d['email'] ?: '—'],
        ['🎂 Date of Birth', $d['dob']],
        ['📚 Program',       $d['program']],
    ];

    $bg   = ['#f5f8ff','#ffffff'];
    $rows_html = '';
    foreach ($rows as $i => [$label, $value]) {
        $c = $bg[$i % 2];
        $rows_html .= "<tr style='background:$c'>
          <td style='padding:10px 14px;font-weight:bold;color:#555;width:42%'>$label</td>
          <td style='padding:10px 14px;color:#1e2d3d'>$value</td></tr>";
    }

    $msg_block = '';
    if ($d['message']) {
        $msg_block = "<div style='margin-top:20px;background:#fff8e6;border-left:4px solid #f9b800;padding:14px 18px;border-radius:6px'>
          <strong style='color:#444'>💬 Message:</strong>
          <p style='margin:8px 0 0;color:#555'>{$d['message']}</p></div>";
    }

    $year = date('Y');
    return <<<HTML
<!DOCTYPE html>
<html>
<body style="margin:0;padding:20px;background:#f0f4ff;font-family:Arial,sans-serif">
<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.10)">

  <div style="background:#1a5fa8;padding:28px 32px;text-align:center">
    <h1 style="color:#fff;margin:0;font-size:22px;letter-spacing:.3px">🌱 Little Millennium Medavakkam</h1>
    <p style="color:#f9b800;margin:8px 0 0;font-size:13px;font-weight:bold">NEW ADMISSION ENQUIRY</p>
  </div>

  <div style="padding:32px">
    <h2 style="color:#1a5fa8;margin:0 0 20px;font-size:17px">📋 Enquiry Details</h2>
    <table style="width:100%;border-collapse:collapse;font-size:14px;border-radius:8px;overflow:hidden">
      $rows_html
    </table>
    $msg_block
    <div style="margin-top:28px;background:#e8f4ff;border-radius:10px;padding:16px 20px;text-align:center">
      <p style="margin:0;color:#1a5fa8;font-size:13px">📍 United Colony, V.G.P Pushpa Nagar, Medavakkam, Chennai – 600100</p>
      <p style="margin:6px 0 0;color:#1a5fa8;font-size:13px">📞 098403 49499 &nbsp;|&nbsp; 🌐 lmmedavakkam.in</p>
    </div>
  </div>

  <div style="background:#1e2d3d;padding:14px 32px;text-align:center">
    <p style="color:rgba(255,255,255,.45);font-size:11px;margin:0">
      © $year Little Millennium Medavakkam — Automated enquiry notification
    </p>
  </div>
</div>
</body></html>
HTML;
}

// ─────────────────────────────────────────────────────
// PRG — handle POST then redirect so refresh doesn't resubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parentName  = htmlspecialchars(trim($_POST['parent_name'] ?? ''));
    $childName   = htmlspecialchars(trim($_POST['child_name'] ?? ''));
    $mobile      = htmlspecialchars(trim($_POST['mobile'] ?? ''));
    $email       = htmlspecialchars(trim($_POST['email'] ?? ''));
    $dob         = htmlspecialchars(trim($_POST['dob'] ?? ''));
    $program     = htmlspecialchars(trim($_POST['program'] ?? ''));
    $message     = htmlspecialchars(trim($_POST['message'] ?? ''));

    if ($parentName && $childName && $mobile && $dob && $program) {
        $subject  = "New Admission Enquiry – $childName | Little Millennium Medavakkam";
        $htmlBody = lm_build_email(compact(
            'parentName','childName','mobile','email','dob','program','message'
        ));
        $sent = lm_smtp_send(NOTIFY_TO, $subject, $htmlBody);
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?status=' . ($sent ? 'success' : 'mailerr') . '#admissions');
    } else {
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?status=invalid#admissions');
    }
    exit;
}

$status = $_GET['status'] ?? '';
$successMessage = $status === 'success'  ? "Enquiry submitted! We'll call you within 24 hours." : '';
$errorMessage   = match($status) {
    'mailerr' => "Your enquiry was received but our notification email failed. We'll still be in touch — or call us on 098403 49499.",
    'invalid' => 'Please fill in all required fields.',
    default   => '',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />

  <!-- Google tag (gtag.js) -->
  <script async src="https://www.googletagmanager.com/gtag/js?id=<?= GADS_TAG_ID ?>"></script>
  <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
    gtag('config', '<?= GADS_TAG_ID ?>');
  </script>
  <script async src="https://www.google.com/recaptcha/api.js?render=<?= RECAPTCHA_SITE_KEY ?>"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>

  <!-- Primary SEO -->
  <title>Best Playschool in Medavakkam Chennai | Little Millennium Medavakkam</title>
  <meta name="description" content="Little Millennium Medavakkam — the best playschool & preschool in Medavakkam, Chennai. Admissions open for Playgroup, Nursery, Junior KG & Senior KG. BLOOm curriculum, certified teachers & safe campus. Call 098403 49499."/>
  <meta name="keywords" content="best playschool in medavakkam, preschool in medavakkam, best preschool in medavakkam chennai, playschool near medavakkam, nursery school medavakkam, kindergarten medavakkam, LKG UKG admission medavakkam, little millennium medavakkam, top preschool medavakkam, play school VGP pushpa nagar, best school for kids medavakkam, early childhood education medavakkam, playgroup admission chennai south, preschool near sholinganallur, preschool near perumbakkam, best playschool chennai south"/>
  <meta name="author" content="Little Millennium Medavakkam"/>
  <meta name="robots" content="index, follow"/>
  <link rel="canonical" href="https://lmmedavakkam.in/"/>
  <link rel="icon" type="image/x-icon" href="favicon.ico"/>
  <link rel="shortcut icon" type="image/x-icon" href="favicon.ico"/>

  <!-- Open Graph (Facebook / WhatsApp preview) -->
  <meta property="og:type" content="website"/>
  <meta property="og:url" content="https://lmmedavakkam.in/"/>
  <meta property="og:title" content="Best Playschool in Medavakkam | Little Millennium"/>
  <meta property="og:description" content="Admissions open 2026–27. Award-winning BLOOm curriculum. Safe, nurturing preschool for ages 1.8–6 in Medavakkam, Chennai."/>
  <meta property="og:image" content="images/logo.png"/>

  <!-- Twitter Card -->
  <meta name="twitter:card" content="summary_large_image"/>
  <meta name="twitter:title" content="Best Playschool in Medavakkam | Little Millennium"/>
  <meta name="twitter:description" content="Admissions open 2026–27. Award-winning BLOOm curriculum. Safe, nurturing preschool for ages 1.8–6 in Medavakkam, Chennai."/>

  <!-- Local Business Schema (Google) -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "Preschool",
    "name": "Little Millennium Medavakkam",
    "description": "Best playschool and preschool in Medavakkam, Chennai offering Playgroup, Nursery, Junior KG and Senior KG with the BLOOm curriculum.",
    "url": "https://lmmedavakkam.in",
    "telephone": "+91-9840349499",
    "address": {
      "@type": "PostalAddress",
      "streetAddress": "United Colony, V.G.P Pushpa Nagar",
      "addressLocality": "Medavakkam",
      "addressRegion": "Tamil Nadu",
      "postalCode": "600100",
      "addressCountry": "IN"
    },
    "geo": {
      "@type": "GeoCoordinates",
      "latitude": "12.9165",
      "longitude": "80.2005"
    },
    "openingHours": "Mo-Sa 09:00-13:00",
    "priceRange": "₹₹",
    "image": "https://lmmedavakkam.in/images/logo.png",
    "sameAs": ["https://www.littlemillennium.com"]
  }
  </script>

  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
      --blue:   #1a5fa8;
      --yellow: #f9b800;
      --red:    #e32536;
      --green:  #3aaa35;
      --orange: #f26522;
      --light:  #f5f8ff;
      --dark:   #1e2d3d;
      --text:   #444;
    }

    body { font-family: 'Poppins', sans-serif; color: var(--text); background: #fff; }

    /* ── NAV ── */
    nav {
      position: sticky; top: 0; z-index: 999;
      background: #fff;
      box-shadow: 0 2px 12px rgba(0,0,0,.10);
      display: flex; align-items: center; justify-content: space-between;
      padding: 10px 40px;
    }
    .nav-logo { display: flex; align-items: center; gap: 10px; }
    .nav-logo img { height: 54px; }
    .nav-logo .branch { font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 1.05rem; color: var(--blue); line-height: 1.2; }
    .nav-logo .branch span { display: block; font-weight: 600; font-size: .78rem; color: var(--orange); }
    .nav-links { display: flex; gap: 28px; list-style: none; }
    .nav-links a { text-decoration: none; font-weight: 600; font-size: .88rem; color: var(--dark); transition: color .2s; }
    .nav-links a:hover { color: var(--blue); }
    .nav-cta {
      background: var(--yellow); color: var(--dark); font-weight: 700; font-size: .88rem;
      padding: 10px 22px; border-radius: 30px; text-decoration: none;
      transition: background .2s, transform .2s;
    }
    .nav-cta:hover { background: var(--orange); color: #fff; transform: translateY(-2px); }

    /* ── HERO ── */
    .hero {
      position: relative; overflow: hidden;
      background: linear-gradient(135deg, #e8f4ff 0%, #fff8e6 100%);
      min-height: 520px; display: flex; align-items: center;
    }
    .hero-bg-shapes span {
      position: absolute; border-radius: 50%; opacity: .12;
    }
    .hero-bg-shapes span:nth-child(1) { width: 420px; height: 420px; background: var(--blue); top: -120px; left: -80px; }
    .hero-bg-shapes span:nth-child(2) { width: 280px; height: 280px; background: var(--yellow); bottom: -80px; right: 200px; }
    .hero-bg-shapes span:nth-child(3) { width: 180px; height: 180px; background: var(--green); top: 40px; right: 80px; }

    .hero-content {
      position: relative; z-index: 2;
      max-width: 1200px; margin: 0 auto; padding: 60px 40px;
      display: flex; align-items: center; gap: 50px; flex-wrap: wrap;
    }
    .hero-text { flex: 1; min-width: 280px; }
    .hero-badge {
      display: inline-block; background: var(--yellow); color: var(--dark);
      font-weight: 700; font-size: .78rem; padding: 5px 14px; border-radius: 20px;
      letter-spacing: .5px; margin-bottom: 16px; text-transform: uppercase;
    }
    .hero-text h1 {
      font-family: 'Nunito', sans-serif; font-size: 2.8rem; font-weight: 900;
      color: var(--blue); line-height: 1.15; margin-bottom: 10px;
    }
    .hero-text h1 span { color: var(--orange); }
    .hero-text p { font-size: 1rem; color: #555; line-height: 1.7; margin-bottom: 28px; max-width: 440px; }
    .hero-btns { display: flex; gap: 14px; flex-wrap: wrap; }
    .btn-primary {
      background: var(--blue); color: #fff; font-weight: 700; font-size: .92rem;
      padding: 13px 28px; border-radius: 30px; text-decoration: none; border: none; cursor: pointer;
      transition: background .2s, transform .2s; display: inline-block;
    }
    .btn-primary:hover { background: #134888; transform: translateY(-2px); }
    .btn-secondary {
      background: transparent; color: var(--blue); font-weight: 700; font-size: .92rem;
      padding: 12px 26px; border-radius: 30px; border: 2.5px solid var(--blue);
      text-decoration: none; cursor: pointer; transition: all .2s; display: inline-block;
    }
    .btn-secondary:hover { background: var(--blue); color: #fff; }

    .hero-image { flex: 1; min-width: 280px; display: flex; justify-content: center; }
    .hero-image img { width: 100%; max-width: 480px; border-radius: 24px; box-shadow: 0 20px 50px rgba(0,0,0,.15); }

    /* ── STATS STRIP ── */
    .stats-strip {
      background: var(--blue); color: #fff;
      display: flex; justify-content: center; flex-wrap: wrap; gap: 0;
    }
    .stat-item {
      padding: 22px 50px; text-align: center; border-right: 1px solid rgba(255,255,255,.2);
    }
    .stat-item:last-child { border-right: none; }
    .stat-item .num { font-family: 'Nunito', sans-serif; font-size: 2rem; font-weight: 900; color: var(--yellow); }
    .stat-item .lbl { font-size: .78rem; opacity: .85; letter-spacing: .5px; margin-top: 2px; }

    /* ── SECTION COMMON ── */
    section { padding: 80px 40px; }
    .section-header { text-align: center; margin-bottom: 50px; }
    .section-tag {
      display: inline-block; background: #fff0d6; color: var(--orange);
      font-weight: 700; font-size: .78rem; padding: 5px 14px; border-radius: 20px;
      letter-spacing: .5px; text-transform: uppercase; margin-bottom: 12px;
    }
    .section-header h2 {
      font-family: 'Nunito', sans-serif; font-size: 2.2rem; font-weight: 900;
      color: var(--dark); margin-bottom: 12px;
    }
    .section-header h2 span { color: var(--blue); }
    .section-header p { color: #666; font-size: .96rem; max-width: 560px; margin: 0 auto; line-height: 1.7; }
    .divider { width: 60px; height: 4px; background: var(--yellow); border-radius: 2px; margin: 14px auto 0; }

    /* ── ABOUT ── */
    #about { background: var(--light); }
    .about-grid {
      max-width: 1100px; margin: 0 auto;
      display: flex; gap: 50px; align-items: center; flex-wrap: wrap;
    }
    .about-img { flex: 1; min-width: 260px; }
    .about-img .img-stack { position: relative; }
    .about-img .img-main {
      width: 100%; border-radius: 20px;
      box-shadow: 0 12px 40px rgba(0,0,0,.13);
      min-height: 280px; overflow: hidden;
    }
    .about-img .img-main img {
      width: 100%; height: 100%; min-height: 280px; object-fit: cover; display: block; border-radius: 20px;
    }
    .about-img .badge-float {
      position: absolute; bottom: -20px; right: -20px;
      background: var(--yellow); border-radius: 16px; padding: 14px 20px;
      box-shadow: 0 6px 20px rgba(0,0,0,.15); text-align: center;
    }
    .about-img .badge-float .bf-num { font-family: 'Nunito', sans-serif; font-size: 1.8rem; font-weight: 900; color: var(--dark); }
    .about-img .badge-float .bf-lbl { font-size: .72rem; font-weight: 600; color: var(--dark); }

    .about-text { flex: 1.2; min-width: 260px; }
    .about-text h2 { font-family: 'Nunito', sans-serif; font-size: 2rem; font-weight: 900; color: var(--dark); margin-bottom: 14px; }
    .about-text h2 span { color: var(--blue); }
    .about-text p { color: #555; line-height: 1.8; margin-bottom: 16px; font-size: .95rem; }
    .features-list { list-style: none; margin-top: 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .features-list li { display: flex; align-items: center; gap: 9px; font-size: .88rem; font-weight: 600; color: var(--dark); }
    .features-list li .icon { font-size: 1.1rem; }

    /* ── PROGRAMS ── */
    #programs { background: #fff; }
    .programs-grid {
      max-width: 1100px; margin: 0 auto;
      display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 24px;
    }
    .program-card {
      border-radius: 20px; padding: 30px 24px; text-align: center;
      box-shadow: 0 4px 20px rgba(0,0,0,.08); transition: transform .25s, box-shadow .25s;
      position: relative; overflow: hidden;
    }
    .program-card:hover { transform: translateY(-6px); box-shadow: 0 12px 35px rgba(0,0,0,.13); }
    .program-card .pc-icon { font-size: 2.8rem; margin-bottom: 14px; }
    .program-card h3 { font-family: 'Nunito', sans-serif; font-size: 1.2rem; font-weight: 800; margin-bottom: 8px; }
    .program-card p { font-size: .83rem; color: #666; line-height: 1.6; }
    .program-card .age-tag {
      display: inline-block; margin-top: 14px;
      padding: 4px 12px; border-radius: 20px; font-size: .75rem; font-weight: 700;
    }
    .pc-blue  { background: #e8f4ff; } .pc-blue h3  { color: var(--blue); }  .pc-blue  .age-tag { background: var(--blue);  color: #fff; }
    .pc-green { background: #e8fae8; } .pc-green h3 { color: var(--green); } .pc-green .age-tag { background: var(--green); color: #fff; }
    .pc-red   { background: #fff0f0; } .pc-red h3   { color: var(--red); }   .pc-red   .age-tag { background: var(--red);   color: #fff; }
    .pc-orange{ background: #fff5e8; } .pc-orange h3{ color: var(--orange);} .pc-orange .age-tag{ background: var(--orange); color: #fff; }

    /* ── GALLERY ── */
    #gallery { background: var(--light); }
    .gallery-grid {
      max-width: 1100px; margin: 0 auto;
      display: grid; grid-template-columns: repeat(4, 1fr); grid-template-rows: auto auto; gap: 14px;
    }
    .gallery-item {
      border-radius: 16px; overflow: hidden; position: relative;
      box-shadow: 0 4px 14px rgba(0,0,0,.1); background: #dde8f5;
      cursor: pointer;
    }
    .gallery-item:first-child { grid-column: span 2; grid-row: span 2; }
    .gallery-item .gi-inner {
      width: 100%; height: 100%; min-height: 150px;
      overflow: hidden; transition: transform .3s;
    }
    .gallery-item .gi-inner img {
      width: 100%; height: 100%; min-height: 150px; object-fit: cover; display: block; transition: transform .3s;
    }
    .gallery-item:first-child .gi-inner { min-height: 340px; }
    .gallery-item:first-child .gi-inner img { min-height: 340px; }
    .gallery-item:hover .gi-inner img { transform: scale(1.06); }
    .gallery-note { text-align: center; margin-top: 18px; color: #888; font-size: .83rem; }

    /* ── WHY US ── */
    #why { background: #fff; }
    .why-grid {
      max-width: 1100px; margin: 0 auto;
      display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 28px;
    }
    .why-card {
      text-align: center; padding: 32px 20px; border-radius: 20px;
      border: 2px solid #eef3fa; transition: border-color .2s, box-shadow .2s;
    }
    .why-card:hover { border-color: var(--blue); box-shadow: 0 8px 28px rgba(26,95,168,.1); }
    .why-card .wc-icon { font-size: 2.5rem; margin-bottom: 14px; }
    .why-card h4 { font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 1.05rem; color: var(--dark); margin-bottom: 8px; }
    .why-card p { font-size: .83rem; color: #666; line-height: 1.6; }

    /* ── ENQUIRY FORM ── */
    #admissions { background: linear-gradient(135deg, var(--blue) 0%, #0d3d73 100%); color: #fff; }
    #admissions .section-header h2 { color: #fff; }
    #admissions .section-header h2 span { color: var(--yellow); }
    #admissions .section-header p { color: rgba(255,255,255,.8); }
    #admissions .section-tag { background: rgba(255,255,255,.2); color: #fff; }
    #admissions .divider { background: var(--yellow); }

    .form-wrapper {
      max-width: 680px; margin: 0 auto;
      background: #fff; border-radius: 24px; padding: 42px 44px;
      box-shadow: 0 20px 60px rgba(0,0,0,.25);
    }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
    .form-group { display: flex; flex-direction: column; gap: 6px; }
    .form-group.full { grid-column: span 2; }
    .form-group label { font-size: .82rem; font-weight: 700; color: #444; letter-spacing: .3px; }
    .form-group input, .form-group select, .form-group textarea {
      padding: 11px 15px; border: 2px solid #e0e8f5; border-radius: 10px;
      font-family: 'Poppins', sans-serif; font-size: .88rem; color: var(--dark);
      outline: none; transition: border-color .2s;
    }
    .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--blue); }
    .form-group textarea { resize: vertical; min-height: 90px; }
    .form-submit {
      grid-column: span 2; margin-top: 6px;
      background: var(--blue); color: #fff; font-family: 'Poppins', sans-serif;
      font-weight: 700; font-size: 1rem; padding: 14px;
      border: none; border-radius: 12px; cursor: pointer; width: 100%;
      transition: background .2s, transform .2s;
    }
    .form-submit:hover { background: var(--orange); transform: translateY(-2px); }
    .form-note { text-align: center; font-size: .78rem; color: #999; margin-top: 12px; }
    .alert { padding: 13px 18px; border-radius: 10px; margin-bottom: 18px; font-size: .88rem; font-weight: 600; }
    .alert-success { background: #e8fae8; color: var(--green); border: 1.8px solid var(--green); }
    .alert-error   { background: #fff0f0; color: var(--red);   border: 1.8px solid var(--red); }

    /* ── CONTACT STRIP ── */
    .contact-strip {
      background: var(--yellow); padding: 28px 40px;
      display: flex; justify-content: center; align-items: center; gap: 50px; flex-wrap: wrap;
    }
    .cs-item { display: flex; align-items: center; gap: 12px; }
    .cs-item .cs-icon { font-size: 1.6rem; }
    .cs-item .cs-info .cs-lbl { font-size: .72rem; font-weight: 700; color: #666; text-transform: uppercase; letter-spacing: .5px; }
    .cs-item .cs-info .cs-val { font-size: .92rem; font-weight: 700; color: var(--dark); }
    .cs-item .cs-info a { color: var(--dark); text-decoration: none; }
    .cs-item .cs-info a:hover { color: var(--blue); }

    /* ── FOOTER ── */
    footer {
      background: var(--dark); color: rgba(255,255,255,.7);
      padding: 44px 40px 20px;
    }
    .footer-grid {
      max-width: 1100px; margin: 0 auto;
      display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 40px; margin-bottom: 36px;
    }
    .footer-brand .fb-name {
      font-family: 'Nunito', sans-serif; font-weight: 900; font-size: 1.3rem;
      color: #fff; margin-bottom: 6px;
    }
    .footer-brand .fb-sub { font-size: .8rem; color: var(--yellow); margin-bottom: 14px; }
    .footer-brand p { font-size: .83rem; line-height: 1.7; max-width: 280px; }
    .footer-col h5 { font-family: 'Nunito', sans-serif; font-weight: 800; font-size: .98rem; color: #fff; margin-bottom: 14px; }
    .footer-col ul { list-style: none; }
    .footer-col ul li { margin-bottom: 9px; font-size: .83rem; }
    .footer-col ul li a { color: rgba(255,255,255,.65); text-decoration: none; transition: color .2s; }
    .footer-col ul li a:hover { color: var(--yellow); }
    .footer-bottom {
      max-width: 1100px; margin: 0 auto;
      border-top: 1px solid rgba(255,255,255,.1); padding-top: 18px;
      display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
      font-size: .78rem; color: rgba(255,255,255,.45);
    }

    /* ── FLOATING CALL BTN ── */
    .float-call {
      position: fixed; bottom: 28px; right: 28px; z-index: 998;
      background: var(--green); color: #fff;
      width: 58px; height: 58px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      font-size: 1.8rem; box-shadow: 0 6px 20px rgba(0,0,0,.25);
      text-decoration: none; transition: transform .2s, background .2s;
    }
    .float-call:hover { transform: scale(1.1); background: #2e8b2a; }

    /* ── RESPONSIVE ── */
    @media (max-width: 820px) {
      nav { padding: 10px 20px; }
      .nav-links { display: none; }
      section { padding: 60px 20px; }
      .hero-content { padding: 50px 20px; flex-direction: column; }
      .gallery-grid { grid-template-columns: 1fr 1fr; }
      .gallery-item:first-child { grid-column: span 2; }
      .footer-grid { grid-template-columns: 1fr; }
      .form-wrapper { padding: 28px 20px; }
      .form-grid { grid-template-columns: 1fr; }
      .form-group.full { grid-column: span 1; }
      .form-submit { grid-column: span 1; }
      .stat-item { padding: 18px 24px; }
    }
    .grecaptcha-badge { visibility: hidden !important; }
  </style>
</head>
<body>

<!-- ── NAV ── -->
<nav>
  <div class="nav-logo">
    <img src="images/logo.png" alt="Little Millennium Medavakkam" style="height:54px;object-fit:contain;border-radius:6px;"/>
    <div class="branch">
      Little Millennium
      <span>Medavakkam · Chennai</span>
    </div>
  </div>
  <ul class="nav-links">
    <li><a href="#about">About</a></li>
    <li><a href="#programs">Programs</a></li>
    <li><a href="#gallery">Gallery</a></li>
    <li><a href="#why">Why Us</a></li>
    <li><a href="#admissions">Admissions</a></li>
  </ul>
  <a href="#admissions" class="nav-cta">Enquire Now</a>
</nav>

<!-- ── HERO ── -->
<section class="hero">
  <div class="hero-bg-shapes"><span></span><span></span><span></span></div>
  <div class="hero-content">
    <div class="hero-text">
      <span class="hero-badge">🎓 Admissions Open 2026–27</span>
      <h1>Where Every Child's<br/><span>Journey Begins</span> 🌟</h1>
      <p>Welcome to Little Millennium Medavakkam — a nurturing preschool where curiosity, creativity, and confidence blossom through play-based learning.</p>
      <div class="hero-btns">
        <a href="#admissions" class="btn-primary">Apply for Admission</a>
        <a href="#about" class="btn-secondary">Learn More</a>
      </div>
    </div>
    <div class="hero-image">
      <img src="https://images.pexels.com/photos/8422142/pexels-photo-8422142.jpeg?auto=compress&cs=tinysrgb&w=900" alt="Children learning at Little Millennium Medavakkam" style="width:100%;max-width:480px;border-radius:24px;box-shadow:0 20px 50px rgba(0,0,0,.18);object-fit:cover;height:320px;"/>
    </div>
  </div>
</section>

<!-- ── STATS ── -->
<div class="stats-strip">
  <div class="stat-item"><div class="num">500+</div><div class="lbl">Happy Graduates</div></div>
  <div class="stat-item"><div class="num">15+</div><div class="lbl">Years of Excellence</div></div>
  <div class="stat-item"><div class="num">20+</div><div class="lbl">Trained Educators</div></div>
  <div class="stat-item"><div class="num">100%</div><div class="lbl">Safe Environment</div></div>
</div>

<!-- ── ABOUT ── -->
<section id="about">
  <div class="about-grid">
    <div class="about-img">
      <div class="img-stack">
        <div class="img-main"><img src="https://images.pexels.com/photos/8613040/pexels-photo-8613040.jpeg?auto=compress&cs=tinysrgb&w=800" alt="Little Millennium Medavakkam classroom"/></div>
        <div class="badge-float">
          <div class="bf-num">⭐ 4.9</div>
          <div class="bf-lbl">Parent Rating</div>
        </div>
      </div>
    </div>
    <div class="about-text">
      <h2>About <span>Little Millennium</span><br/>Medavakkam</h2>
      <p>Little Millennium Medavakkam is part of India's leading preschool chain, dedicated to providing a joyful, safe, and stimulating environment for children aged 1.8 to 6 years.</p>
      <p>Our internationally benchmarked <strong>BLOOm curriculum</strong> is designed to nurture every dimension of a child's growth — cognitive, social, emotional, and physical — through structured play, exploration, and guided learning.</p>
      <p>Located in the heart of <strong>V.G.P Pushpa Nagar, Medavakkam</strong>, our school is easily accessible and equipped with child-safe infrastructure designed for young learners.</p>
      <ul class="features-list">
        <li><span class="icon">✅</span> BLOOm Next-Gen Curriculum</li>
        <li><span class="icon">✅</span> CCTV-monitored campus</li>
        <li><span class="icon">✅</span> Trained & certified staff</li>
        <li><span class="icon">✅</span> Activity-based learning</li>
        <li><span class="icon">✅</span> Parent-teacher connect app</li>
        <li><span class="icon">✅</span> Hygienic meals & nutrition</li>
      </ul>
    </div>
  </div>
</section>

<!-- ── PROGRAMS ── -->
<section id="programs">
  <div class="section-header">
    <span class="section-tag">📚 Our Programs</span>
    <h2>Classes Designed for <span>Every Stage</span></h2>
    <p>We offer age-appropriate programs that respect each child's pace of development and celebrate their individuality.</p>
    <div class="divider"></div>
  </div>
  <div class="programs-grid">
    <div class="program-card pc-blue">
      <div class="pc-icon">👶</div>
      <h3>Playgroup</h3>
      <p>A gentle introduction to school life focused on sensory play, socialisation, and building trust.</p>
      <span class="age-tag">1.8 – 3 Years</span>
    </div>
    <div class="program-card pc-green">
      <div class="pc-icon">🌸</div>
      <h3>Nursery</h3>
      <p>Structured activities to develop language, motor skills, and curiosity through hands-on exploration.</p>
      <span class="age-tag">3 – 4 Years</span>
    </div>
    <div class="program-card pc-red">
      <div class="pc-icon">🎨</div>
      <h3>Junior KG</h3>
      <p>Early literacy, numeracy, and creative arts lay the foundation for formal schooling.</p>
      <span class="age-tag">4 – 5 Years</span>
    </div>
    <div class="program-card pc-orange">
      <div class="pc-icon">🚀</div>
      <h3>Senior KG</h3>
      <p>School-readiness skills, critical thinking, and confidence building for the big transition.</p>
      <span class="age-tag">5 – 6 Years</span>
    </div>
  </div>
</section>

<!-- ── GALLERY ── -->
<section id="gallery">
  <div class="section-header">
    <span class="section-tag">📸 Gallery</span>
    <h2>Life at Little Millennium <span>Medavakkam</span></h2>
    <p>A peek into the vibrant, joyful world inside our classrooms and beyond.</p>
    <div class="divider"></div>
  </div>
  <div class="gallery-grid">
    <div class="gallery-item"><div class="gi-inner"><img src="https://images.pexels.com/photos/1148998/pexels-photo-1148998.jpeg?auto=compress&cs=tinysrgb&w=900" alt="Kids playing at school"/></div></div>
    <div class="gallery-item"><div class="gi-inner"><img src="https://images.pexels.com/photos/3662667/pexels-photo-3662667.jpeg?auto=compress&cs=tinysrgb&w=600" alt="Children doing art and craft"/></div></div>
    <div class="gallery-item"><div class="gi-inner"><img src="https://images.pexels.com/photos/8613089/pexels-photo-8613089.jpeg?auto=compress&cs=tinysrgb&w=600" alt="Kids outdoors"/></div></div>
    <div class="gallery-item"><div class="gi-inner"><img src="https://images.pexels.com/photos/261895/pexels-photo-261895.jpeg?auto=compress&cs=tinysrgb&w=600" alt="Children reading books"/></div></div>
    <div class="gallery-item"><div class="gi-inner"><img src="https://images.pexels.com/photos/8535214/pexels-photo-8535214.jpeg?auto=compress&cs=tinysrgb&w=600" alt="Preschool activities"/></div></div>
  </div>
</section>

<!-- ── WHY US ── -->
<section id="why">
  <div class="section-header">
    <span class="section-tag">💡 Why Choose Us</span>
    <h2>Why Parents <span>Love Us</span></h2>
    <p>We go beyond academics to build confident, curious, and compassionate little humans.</p>
    <div class="divider"></div>
  </div>
  <div class="why-grid">
    <div class="why-card">
      <div class="wc-icon">🧠</div>
      <h4>BLOOm Curriculum</h4>
      <p>India's award-winning next-gen curriculum for future-ready learning.</p>
    </div>
    <div class="why-card">
      <div class="wc-icon">🛡️</div>
      <h4>Safe & Secure</h4>
      <p>Child-proofed campus with CCTV, trained staff, and strict visitor protocols.</p>
    </div>
    <div class="why-card">
      <div class="wc-icon">🎓</div>
      <h4>Expert Educators</h4>
      <p>Certified early-childhood educators with ongoing professional development.</p>
    </div>
    <div class="why-card">
      <div class="wc-icon">📱</div>
      <h4>Parent Connect</h4>
      <p>Real-time updates on your child's day, milestones, and activities via app.</p>
    </div>
    <div class="why-card">
      <div class="wc-icon">🌍</div>
      <h4>Global Standards</h4>
      <p>Part of India's largest preschool network with 5,000+ centres nationwide.</p>
    </div>
    <div class="why-card">
      <div class="wc-icon">🎉</div>
      <h4>Holistic Growth</h4>
      <p>Sports, arts, music, and yoga alongside academics for all-round development.</p>
    </div>
  </div>
</section>

<!-- ── ENQUIRY FORM ── -->
<section id="admissions">
  <div class="section-header">
    <span class="section-tag">📋 Admissions 2026–27</span>
    <h2>Book a Free <span>School Tour</span></h2>
    <p>Fill in your details and our team will get back to you within 24 hours.</p>
    <div class="divider"></div>
  </div>
  <div class="form-wrapper">
    <?php if ($successMessage): ?>
      <div class="alert alert-success">✅ <?= $successMessage ?></div>
    <?php elseif ($errorMessage): ?>
      <div class="alert alert-error">⚠️ <?= $errorMessage ?></div>
    <?php endif; ?>

    <form id="enquiryForm" method="POST" action="#admissions">
      <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response"/>
      <div class="form-grid">
        <div class="form-group">
          <label>Parent / Guardian Name *</label>
          <input type="text" name="parent_name" placeholder="Your full name"
                 value="<?= htmlspecialchars($_POST['parent_name'] ?? '') ?>" required/>
        </div>
        <div class="form-group">
          <label>Child's Name *</label>
          <input type="text" name="child_name" placeholder="Child's full name"
                 value="<?= htmlspecialchars($_POST['child_name'] ?? '') ?>" required/>
        </div>
        <div class="form-group">
          <label>Mobile Number *</label>
          <input type="tel" name="mobile" placeholder="+91 XXXXX XXXXX"
                 value="<?= htmlspecialchars($_POST['mobile'] ?? '') ?>" required/>
        </div>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" name="email" placeholder="your@email.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"/>
        </div>
        <div class="form-group">
          <label>Child's Date of Birth *</label>
          <input type="date" name="dob"
                 value="<?= htmlspecialchars($_POST['dob'] ?? '') ?>" required/>
        </div>
        <div class="form-group">
          <label>Program Interested In *</label>
          <select name="program" required>
            <option value="">Select program</option>
            <?php
            $programs = [
              'Playgroup (1.8 – 2.5 yrs)',
              'Nursery (2.5 – 3.5 yrs)',
              'Junior KG (3.5 – 4.5 yrs)',
              'Senior KG (4.5 – 6 yrs)',
            ];
            foreach ($programs as $p):
              $selected = (($_POST['program'] ?? '') === $p) ? ' selected' : '';
            ?>
              <option<?= $selected ?>><?= htmlspecialchars($p) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Message / Any Questions</label>
          <textarea name="message" placeholder="Tell us anything you'd like us to know…"><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="form-submit">Submit Enquiry 🚀</button>
      </div>
    </form>
    <p class="form-note">🔒 Your information is safe with us. We will never share your details.<br/>
      <span style="font-size:.72rem;color:#bbb;">This site is protected by reCAPTCHA — <a href="https://policies.google.com/privacy" target="_blank" style="color:#bbb;">Privacy Policy</a> &amp; <a href="https://policies.google.com/terms" target="_blank" style="color:#bbb;">Terms</a> apply.</span>
    </p>
  </div>
</section>

<!-- ── CONTACT STRIP ── -->
<div class="contact-strip">
  <div class="cs-item">
    <div class="cs-icon">📍</div>
    <div class="cs-info">
      <div class="cs-lbl">Address</div>
      <div class="cs-val">United Colony, V.G.P Pushpa Nagar,<br/>Medavakkam, Chennai – 600100</div>
    </div>
  </div>
  <div class="cs-item">
    <div class="cs-icon">📞</div>
    <div class="cs-info">
      <div class="cs-lbl">Call Us</div>
      <div class="cs-val"><a href="tel:09840349499">098403 49499</a></div>
    </div>
  </div>
  <div class="cs-item">
    <div class="cs-icon">🕘</div>
    <div class="cs-info">
      <div class="cs-lbl">School Hours</div>
      <div class="cs-val">Mon – Sat · 9:00 AM – 1:00 PM</div>
    </div>
  </div>
</div>

<!-- ── FOOTER ── -->
<footer>
  <div class="footer-grid">
    <div class="footer-brand">
      <div class="fb-name">🌱 Little Millennium Medavakkam</div>
      <div class="fb-sub">THE FIRST BIG STEP</div>
      <p>United Colony, V.G.P Pushpa Nagar, Medavakkam, Chennai, Tamil Nadu 600100.<br/>Part of the Little Millennium family — India's leading preschool network.</p>
    </div>
    <div class="footer-col">
      <h5>Quick Links</h5>
      <ul>
        <li><a href="#about">About Us</a></li>
        <li><a href="#programs">Our Programs</a></li>
        <li><a href="#gallery">Gallery</a></li>
        <li><a href="#why">Why Us</a></li>
        <li><a href="#admissions">Admissions</a></li>
        <li><a href="privacy-policy.php">Privacy Policy</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h5>Contact</h5>
      <ul>
        <li><a href="tel:09840349499">📞 098403 49499</a></li>
        <li><a href="mailto:medavakkam@littlemillennium.com">✉️ Email Us</a></li>
        <li><a href="https://maps.google.com/?q=Medavakkam+Chennai" target="_blank">🗺️ Get Directions</a></li>
        <li><a href="#">🌐 littlemillennium.com</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <span>© <?= date('Y') ?> Little Millennium Medavakkam. All rights reserved.</span>
    <span><a href="privacy-policy.php" style="color:rgba(255,255,255,.45);text-decoration:none;">Privacy Policy</a> &nbsp;·&nbsp; Powered by Little Millennium Network</span>
  </div>
</footer>

<!-- Floating Call Button -->
<a class="float-call" href="tel:09840349499" title="Call us">📞</a>

<script>
  document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
      const target = document.querySelector(a.getAttribute('href'));
      if (target) { e.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
  });

  const observer = new IntersectionObserver(entries => {
    entries.forEach(en => {
      if (en.isIntersecting) { en.target.style.opacity = 1; en.target.style.transform = 'translateY(0)'; }
    });
  }, { threshold: 0.12 });

  document.querySelectorAll('.program-card, .why-card, .gallery-item').forEach(el => {
    el.style.opacity = 0;
    el.style.transform = 'translateY(24px)';
    el.style.transition = 'opacity .5s ease, transform .5s ease';
    observer.observe(el);
  });

  const enquiryForm = document.getElementById('enquiryForm');
  if (enquiryForm) {
    enquiryForm.addEventListener('submit', function(e) {
      e.preventDefault();
      if (typeof grecaptcha === 'undefined') {
        enquiryForm.submit();
        return;
      }
      grecaptcha.ready(function() {
        grecaptcha.execute('<?= RECAPTCHA_SITE_KEY ?>', {action: 'enquiry_submit'}).then(function(token) {
          document.getElementById('g-recaptcha-response').value = token;
          enquiryForm.submit();
        });
      });
    });
  }

  <?php if ($status): ?>
  document.getElementById('admissions').scrollIntoView({ behavior: 'smooth', block: 'start' });
  <?php endif; ?>

  <?php if ($successMessage): ?>
  gtag('event', 'conversion', { 'send_to': '<?= GADS_CONVERSION_LABEL ?>' });
  <?php endif; ?>
</script>
</body>
</html>
