<?php
$pageTitle = "Analytics - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();
?>
<div class="container-fluid p-4">
    <div class="card-custom p-4">
        <h4 class="fw-bold text-primary mb-3"><i class="bi bi-graph-up me-2"></i> Performance Analytics</h4>
        <p class="text-muted">Visual analytics for practical performance and attendance trends across all batches.</p>
        <div class="row g-4 mt-2">
            <div class="col-md-6">
                <div class="border rounded p-3 bg-white">
                    <h6>Attendance Ratio</h6>
                    <div style="height: 250px;">
                        <canvas id="attChartCanvas"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="border rounded p-3 bg-white">
                    <h6>Assessment Score Distribution</h6>
                    <div style="height: 250px;">
                        <canvas id="perfChartCanvas"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if(typeof renderAttendanceChart === 'function') {
        renderAttendanceChart('attChartCanvas', 85, 15);
    }
    if(typeof renderPerformanceChart === 'function') {
        renderPerformanceChart('perfChartCanvas', ['Exp 1', 'Exp 2', 'Exp 3', 'Exp 4'], [23, 24, 22, 25]);
    }
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
