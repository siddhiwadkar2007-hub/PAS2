<?php
// Practical Assessment ERP - Reusable Pagination Helper

function renderPagination($currentPage, $totalPages, $baseUrl, $queryParams = []) {
    if ($totalPages <= 1) {
        return;
    }

    // Build base query string preserving existing filter params
    unset($queryParams['page']);
    $queryString = http_build_query($queryParams);
    $delim = strpos($baseUrl, '?') !== false ? '&' : '?';
    $pageUrl = function($p) use ($baseUrl, $queryString, $delim) {
        $qs = $queryString ? "{$queryString}&page={$p}" : "page={$p}";
        return "{$baseUrl}{$delim}{$qs}";
    };

    echo '<nav aria-label="Page navigation" class="mt-4">';
    echo '<ul class="pagination pagination-sm justify-content-center mb-0">';

    // Previous button
    if ($currentPage > 1) {
        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl($currentPage - 1)) . '"><i class="bi bi-chevron-left"></i> Prev</a></li>';
    } else {
        echo '<li class="page-item disabled"><span class="page-link"><i class="bi bi-chevron-left"></i> Prev</span></li>';
    }

    // Numbered pages
    $startPage = max(1, $currentPage - 2);
    $endPage = min($totalPages, $currentPage + 2);

    if ($startPage > 1) {
        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl(1)) . '">1</a></li>';
        if ($startPage > 2) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }

    for ($i = $startPage; $i <= $endPage; $i++) {
        if ($i == $currentPage) {
            echo '<li class="page-item active" aria-current="page"><span class="page-link bg-primary border-primary">' . $i . '</span></li>';
        } else {
            echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl($i)) . '">' . $i . '</a></li>';
        }
    }

    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl($totalPages)) . '">' . $totalPages . '</a></li>';
    }

    // Next button
    if ($currentPage < $totalPages) {
        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl($currentPage + 1)) . '">Next <i class="bi bi-chevron-right"></i></a></li>';
    } else {
        echo '<li class="page-item disabled"><span class="page-link">Next <i class="bi bi-chevron-right"></i></span></li>';
    }

    echo '</ul>';
    echo '</nav>';
}
