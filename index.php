<?php
$pageTitle = 'RescueMind | Smarter Disaster Response';
require_once __DIR__ . '/includes/header.php';
?>
<main>
    <section class="hero">
        <div class="container">
            <div class="row align-items-center gy-5">
                <div class="col-lg-7">
                    <p class="section-kicker mb-3">AI-assisted emergency coordination</p>
                    <h1>Smarter Disaster Response <span>Starts Here.</span></h1>
                    <p class="hero-copy mt-4">RescueMind connects communities, emergency coordinators and rescue teams through intelligent disaster reporting and response management.</p>
                    <div class="d-flex flex-wrap gap-3 mt-4">
                        <a class="btn btn-success btn-lg px-4" href="<?= $baseUrl ?>/reports/create.php">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>Report Emergency
                        </a>
                        <a class="btn btn-outline-success btn-lg px-4" href="#features">Explore Platform</a>
                        <a class="btn btn-outline-secondary btn-lg px-4" href="<?= $baseUrl ?>/volunteers/register.php">Offer Help</a>
                        <a class="btn btn-outline-secondary btn-lg px-4" href="<?= $baseUrl ?>/missing-persons/index.php">Missing Persons</a>
                        <a class="btn btn-outline-secondary btn-lg px-4" href="<?= $baseUrl ?>/help/nearby.php">Find Nearby Help</a>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="hero-panel">
                        <img class="hero-logo" src="<?= $baseUrl ?>/assets/images/rescuemind-logo.jpeg" alt="RescueMind — Emergency Response &amp; Disaster Management. Be prepared. Stay safe.">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section-space" id="about">
        <div class="container">
            <div class="row align-items-center gy-4">
                <div class="col-lg-5">
                    <p class="section-kicker">About RescueMind</p>
                    <h2 class="section-title">Clear information. Faster coordination.</h2>
                </div>
                <div class="col-lg-7">
                    <p class="section-copy mb-0">RescueMind provides a structured way for citizens to report disasters, coordinators to verify incidents and rescue teams to manage assignments. AI supports analysis, while trained people remain responsible for every decision.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="section-space pt-0" id="features">
        <div class="container">
            <div class="text-center mb-5">
                <p class="section-kicker">How it works</p>
                <h2 class="section-title">From report to coordinated response</h2>
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="step-number">1</div>
                        <h3>Report an incident</h3>
                        <p>Submit the disaster type, location, description and optional evidence.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="step-number">2</div>
                        <h3>Verify and prioritize</h3>
                        <p>Coordinate review with AI-assisted summaries and human approval.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="step-number">3</div>
                        <h3>Coordinate rescue</h3>
                        <p>Assign teams, monitor response progress and record important updates.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section-space bg-white">
        <div class="container">
            <div class="text-center mb-5">
                <p class="section-kicker">Main features</p>
                <h2 class="section-title">Built for responsible emergency action</h2>
            </div>
            <div class="row g-4">
                <?php
                $features = [
                    ['geo-alt', 'Map-based reporting', 'Pin exact incident coordinates using Leaflet and OpenStreetMap.'],
                    ['cpu', 'Gemini-assisted analysis', 'Generate structured summaries that coordinators review and can override.'],
                    ['people', 'Role-based access', 'Separate tools for citizens, coordinators, rescue teams and administrators.'],
                    ['clipboard2-check', 'Incident tracking', 'Maintain a clear status history from pending to resolved.'],
                    ['bell', 'Notifications', 'Keep participants informed when important incident events occur.'],
                    ['box-seam', 'Resource records', 'Track supplies, distributions and low-stock quantities.'],
                    ['broadcast-pin', 'Emergency command centre', 'Monitor active emergencies, affected people, available supplies and urgent locations.'],
                    ['speedometer2', 'Intelligent priority engine', 'Estimate urgency from injuries, affected people, vulnerability, road access and essential needs.'],
                    ['diagram-3', 'Smart resource allocation', 'Recommend food, water and medical supplies without exceeding reported needs or available stock.'],
                    ['signpost-split', 'Rescue route intelligence', 'Compare mapped route alternatives and flag nearby reported road blockages.'],
                    ['stars', 'AI emergency report generator', 'Generate a human-reviewed response plan that explains priorities, shortages and actions.'],
                ];
                foreach ($features as [$icon, $title, $description]): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="feature-card">
                            <div class="icon-box"><i class="bi bi-<?= esc($icon) ?>"></i></div>
                            <h3><?= esc($title) ?></h3>
                            <p><?= esc($description) ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="section-space" id="disasters">
        <div class="container">
            <div class="text-center mb-5">
                <p class="section-kicker">Disaster categories</p>
                <h2 class="section-title">Report the incident clearly</h2>
            </div>
            <div class="row g-3 row-cols-2 row-cols-md-3 row-cols-lg-6">
                <?php
                $categories = [
                    ['water', 'Flood'],
                    ['cloud-rain', 'Landslide'],
                    ['activity', 'Earthquake'],
                    ['fire', 'Fire'],
                    ['wind', 'Storm'],
                    ['three-dots', 'Other'],
                ];
                foreach ($categories as [$icon, $name]): ?>
                    <div class="col">
                        <div class="disaster-card"><i class="bi bi-<?= esc($icon) ?>"></i><div class="mt-2 fw-bold"><?= esc($name) ?></div></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="section-space bg-white">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-4"><div class="info-card"><h3>Why RescueMind</h3></div></div>
                <div class="col-lg-8">
                    <div class="row g-4">
                        <div class="col-md-4"><div class="feature-card"><h3>Human-centered</h3><p>AI recommendations do not replace coordinator decisions.</p></div></div>
                        <div class="col-md-4"><div class="feature-card"><h3>Location-aware</h3><p>Real submitted coordinates appear on operational maps.</p></div></div>
                        <div class="col-md-4"><div class="feature-card"><h3>Accountable</h3><p>Important changes are preserved in activity records.</p></div></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
