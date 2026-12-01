<?php
/*
 * index.php – the public HOME page (about the system + three doors):
 *   Staff login  ->  staff_login.php
 *   Submit a request (students)  ->  request_form.php
 *   Track a request (students)   ->  request_status.php
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

// Already logged in? Go straight to the dashboard.
if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$pageTitle = 'Home';
require __DIR__ . '/includes/header.php';
?>

<main>
    <?php if ($f = get_flash()): ?>
        <p class="message <?= e($f['type']) ?>" role="alert" style="max-width:880px;margin:16px auto 0;background:#fff;padding:10px 14px;border-radius:10px;">
            <?= e($f['text']) ?></p>
    <?php endif; ?>

    <!-- ========== About the system (boxed so it stands out) ========== -->
    <section class="hero" aria-labelledby="about-title">
        <img src="logo1.png" alt="OrganizED logo">
        <h1 id="about-title">OrganizED</h1>
        <p class="tagline">Digital Records and Workflow Management System</p>
        <p>OrganizED is the one place where the College of Education Local Student Government keeps
           its documents, answers student requests, plans activities and tasks, records attendance and
           finances, and prepares reports. Officers sign in with their own account and see only what
           their committee and role allow. Students do not need an account: they send a request and
           follow its progress with a reference number.</p>
    </section>

    <!-- ========== The three doors, side by side ========== -->
    <section class="home-cards" aria-label="What would you like to do?">
        <article class="home-card">
            <svg class="big-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.5 3.6-7 8-7s8 2.5 8 7"/></svg>
            <h2>Staff login</h2>
            <p>For LSG officers, administrators and the President / Vice President. Open the dashboard,
               documents, requests, calendar, tasks and reports.</p>
            <a class="btn-card" href="staff_login.php">Log in</a>
        </article>
        <article class="home-card">
            <svg class="big-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v12H8l-4 4z"/><path d="M8 9h8M8 12h5"/></svg>
            <h2>Submit a request</h2>
            <p>Students: send a request to the LSG (certification, event proposal, equipment, concern or
               suggestion). You get a reference number right away.</p>
            <a class="btn-card" href="request_form.php">Submit a request</a>
        </article>
        <article class="home-card">
            <svg class="big-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
            <h2>Track a request</h2>
            <p>Students: type the reference number you received to see the status and updates of your
               request.</p>
            <a class="btn-card" href="request_status.php">Track my request</a>
        </article>
    </section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
