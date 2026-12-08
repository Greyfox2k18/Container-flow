<?php
if (file_exists("install/index.php")) {
	//perform redirect if installer files exist
	//this if{} block may be deleted once installed
	header("Location: install/index.php");
	exit;
}
require_once 'users/init.php';
require_once $abs_us_root . $us_url_root . 'users/includes/template/prep.php';
?>
<style>
	/* Scoped to .cf-landing so nothing leaks into the UserSpice theme */
	.cf-landing { --cf-ink:#0f172a; --cf-muted:#64748b; --cf-accent:#f59e0b; --cf-accent-d:#d97706; --cf-bg:#f8fafc; --cf-line:#e2e8f0; color:var(--cf-ink); }
	.cf-landing * { box-sizing:border-box; }
	.cf-wrap { max-width:1100px; margin:0 auto; padding:0 20px; }

	/* Hero */
	.cf-hero { background:linear-gradient(135deg,#0f172a 0%,#1e293b 60%,#334155 100%); color:#fff; padding:90px 0 80px; text-align:center; position:relative; overflow:hidden; }
	.cf-hero:after { content:""; position:absolute; inset:0; background:repeating-linear-gradient(90deg,rgba(255,255,255,.035) 0 2px,transparent 2px 44px); pointer-events:none; }
	.cf-hero .cf-wrap { position:relative; z-index:1; }
	.cf-eyebrow { display:inline-block; font-size:12px; letter-spacing:.14em; text-transform:uppercase; color:var(--cf-accent); border:1px solid rgba(245,158,11,.5); border-radius:999px; padding:5px 14px; margin-bottom:22px; }
	.cf-hero h1 { font-size:clamp(34px,6vw,60px); font-weight:800; line-height:1.08; margin:0 0 18px; color:#fff; }
	.cf-hero h1 span { color:var(--cf-accent); }
	.cf-hero p.cf-lead { font-size:clamp(16px,2.2vw,20px); max-width:640px; margin:0 auto 34px; color:#cbd5e1; line-height:1.55; }
	.cf-btn { display:inline-block; padding:13px 28px; border-radius:8px; font-weight:700; font-size:16px; text-decoration:none !important; margin:6px; transition:transform .12s, background .12s; }
	.cf-btn:hover { transform:translateY(-2px); }
	.cf-btn-primary { background:var(--cf-accent); color:#111827 !important; }
	.cf-btn-primary:hover { background:var(--cf-accent-d); }
	.cf-btn-ghost { border:2px solid #475569; color:#fff !important; }
	.cf-btn-ghost:hover { border-color:#fff; }

	/* Stage tracker */
	.cf-flow { background:#fff; border-bottom:1px solid var(--cf-line); padding:38px 0; }
	.cf-flow h2 { text-align:center; font-size:14px; letter-spacing:.14em; text-transform:uppercase; color:var(--cf-muted); margin:0 0 20px; }
	.cf-steps { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; list-style:none; margin:0; padding:0; }
	.cf-steps li { display:flex; align-items:center; gap:10px; background:var(--cf-bg); border:1px solid var(--cf-line); border-radius:10px; padding:12px 20px; font-weight:700; }
	.cf-steps li small { display:block; font-weight:400; color:var(--cf-muted); font-size:12px; }
	.cf-steps li i.cf-num { width:28px; height:28px; border-radius:50%; background:var(--cf-ink); color:#fff; font-style:normal; font-size:13px; display:flex; align-items:center; justify-content:center; flex:none; }
	.cf-steps li.cf-arrow { background:none; border:0; padding:0; color:#94a3b8; font-size:20px; }

	/* Features */
	.cf-features { background:var(--cf-bg); padding:70px 0; }
	.cf-section-title { text-align:center; margin-bottom:44px; }
	.cf-section-title h2 { font-size:clamp(26px,4vw,36px); font-weight:800; margin:0 0 10px; }
	.cf-section-title p { color:var(--cf-muted); margin:0; font-size:17px; }
	.cf-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(290px,1fr)); gap:20px; }
	.cf-card { background:#fff; border:1px solid var(--cf-line); border-radius:14px; padding:26px; transition:box-shadow .15s, transform .15s; }
	.cf-card:hover { box-shadow:0 10px 28px rgba(15,23,42,.09); transform:translateY(-3px); }
	.cf-icon { width:46px; height:46px; border-radius:11px; background:#fef3c7; color:var(--cf-accent-d); display:flex; align-items:center; justify-content:center; font-size:20px; margin-bottom:16px; }
	.cf-card h3 { font-size:18px; font-weight:700; margin:0 0 8px; }
	.cf-card p { margin:0; color:var(--cf-muted); line-height:1.55; font-size:15px; }

	/* Who it's for */
	.cf-who { background:#fff; padding:60px 0; }
	.cf-cols { display:grid; grid-template-columns:repeat(auto-fit,minmax(250px,1fr)); gap:30px; }
	.cf-cols h3 { font-size:17px; font-weight:800; margin:0 0 6px; }
	.cf-cols p { color:var(--cf-muted); margin:0; line-height:1.55; font-size:15px; }
	.cf-cols h3 i { color:var(--cf-accent-d); margin-right:8px; }

	/* CTA */
	.cf-cta { background:var(--cf-ink); color:#fff; text-align:center; padding:64px 0; }
	.cf-cta h2 { font-size:clamp(24px,4vw,34px); font-weight:800; margin:0 0 12px; color:#fff; }
	.cf-cta p { color:#cbd5e1; margin:0 0 26px; font-size:17px; }

	@media (max-width:600px) {
		.cf-hero { padding:64px 0 56px; }
		.cf-steps li.cf-arrow { display:none; }
		.cf-steps li { width:100%; }
	}
</style>

<main class="cf-landing">

	<!-- HERO -->
	<section class="cf-hero">
		<div class="cf-wrap">
			<span class="cf-eyebrow">Container tracking for warehouses</span>
			<h1>Every container.<br><span>Every photo. Every step.</span></h1>
			<p class="cf-lead">Container Flow keeps inbound and outbound container work organized from the dock door to the final sign-off, with photo proof your customers can see.</p>
			<?php if ($user->isLoggedIn()) { ?>
				<a class="cf-btn cf-btn-primary" href="<?= $us_url_root ?>usersc/container_dashboard.php"><span class="fa fa-th-large"></span>&nbsp; Go to Dashboard</a>
			<?php } else { ?>
				<a class="cf-btn cf-btn-primary" href="<?= $us_url_root ?>users/login.php"><span class="fa fa-sign-in"></span>&nbsp; <?= lang("SIGNIN_TEXT"); ?></a>
				<?php if ($settings->registration == 1) { ?>
					<a class="cf-btn cf-btn-ghost" href="<?= $us_url_root ?>users/join.php"><span class="fa fa-user-plus"></span>&nbsp; <?= lang("SIGNUP_TEXT"); ?></a>
				<?php } ?>
			<?php } ?>
		</div>
	</section>

	<!-- WORKFLOW -->
	<section class="cf-flow">
		<div class="cf-wrap">
			<h2>One simple workflow</h2>
			<ul class="cf-steps">
				<li><i class="cf-num">1</i><div>Pending<small>Container arrives</small></div></li>
				<li class="cf-arrow">&rarr;</li>
				<li><i class="cf-num">2</i><div>In progress<small>Crew unloads &amp; shoots photos</small></div></li>
				<li class="cf-arrow">&rarr;</li>
				<li><i class="cf-num">3</i><div>Completed<small>Customer notified</small></div></li>
				<li class="cf-arrow">&rarr;</li>
				<li><i class="cf-num">4</i><div>Reviewed<small>Supervisor sign-off</small></div></li>
			</ul>
		</div>
	</section>

	<!-- FEATURES -->
	<section class="cf-features">
		<div class="cf-wrap">
			<div class="cf-section-title">
				<h2>Built for the warehouse floor</h2>
				<p>Fast on a phone, clear on a desktop, and no paperwork to chase.</p>
			</div>
			<div class="cf-grid">
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-camera"></span></div>
					<h3>Photo documentation</h3>
					<p>Capture photos right from the dock. Each customer can have its own required photo types, and images are auto-rotated so they always look right.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-mobile"></span></div>
					<h3>Mobile-first dashboard</h3>
					<p>Floor crews see what needs doing and update containers from a phone, with fast search and paging that handles a big backlog.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-users"></span></div>
					<h3>Customer portal</h3>
					<p>Give clients their own login to view their containers and photos, so there are fewer "can you send me a picture?" emails.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-envelope"></span></div>
					<h3>Automatic notifications</h3>
					<p>Customers and supervisors get emailed when work completes. Templates are fully editable, and missing-photo alerts catch gaps early.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-file-excel-o"></span></div>
					<h3>Reports &amp; exports</h3>
					<p>Schedule reports or trigger them by event, plus a daily digest and one-click Excel exports for the numbers you need.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-barcode"></span></div>
					<h3>SKU lot &amp; expiry scanning</h3>
					<p>Scan lots and expiration dates by barcode or snap a photo and let the app read it. Export per session or for the whole container.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-building-o"></span></div>
					<h3>Multi-warehouse</h3>
					<p>Run several locations in one system. Staff only see the warehouse they belong to.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-archive"></span></div>
					<h3>Archive &amp; backup</h3>
					<p>Reviewed containers can be archived safely, with automatic Google Drive backups so your records are never at risk.</p>
				</div>
				<div class="cf-card">
					<div class="cf-icon"><span class="fa fa-lock"></span></div>
					<h3>Role-based access</h3>
					<p>Floor workers, supervisors, and customers each get just the screens they need, nothing more.</p>
				</div>
			</div>
		</div>
	</section>

	<!-- WHO IT'S FOR -->
	<section class="cf-who">
		<div class="cf-wrap">
			<div class="cf-section-title">
				<h2>Everyone sees what they need</h2>
			</div>
			<div class="cf-cols">
				<div>
					<h3><span class="fa fa-truck"></span>Warehouse crews</h3>
					<p>Open a container, take the required photos, mark it done. That's it.</p>
				</div>
				<div>
					<h3><span class="fa fa-check-square-o"></span>Supervisors</h3>
					<p>Review finished work, spot missing photos, and sign off with confidence.</p>
				</div>
				<div>
					<h3><span class="fa fa-handshake-o"></span>Customers</h3>
					<p>Get notified when it's done and see the proof for yourself, anytime.</p>
				</div>
			</div>
		</div>
	</section>

	<!-- CTA -->
	<section class="cf-cta">
		<div class="cf-wrap">
			<h2>Ready to get started?</h2>
			<p>Sign in to see your containers.</p>
			<?php if ($user->isLoggedIn()) { ?>
				<a class="cf-btn cf-btn-primary" href="<?= $us_url_root ?>usersc/container_dashboard.php">Go to Dashboard</a>
			<?php } else { ?>
				<a class="cf-btn cf-btn-primary" href="<?= $us_url_root ?>users/login.php"><?= lang("SIGNIN_TEXT"); ?></a>
			<?php } ?>
		</div>
	</section>

	<?php languageSwitcher(); ?>
</main>

<!-- Place any per-page javascript here -->
<?php require_once $abs_us_root . $us_url_root . 'users/includes/html_footer.php'; ?>
