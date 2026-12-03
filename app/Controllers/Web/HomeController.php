<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Models\CourseModel;

class HomeController extends BaseController
{
    public function index(): string
    {
        $home         = $this->settings->all();
        $showFeatured = ($home['home_show_featured'] ?? '1') === '1';
        $showRecent   = ($home['home_show_recent'] ?? '0') === '1';

        $featured = $recent = [];
        $stats    = ['courses' => 0, 'lessons' => 0];

        // The homepage must still render before the database is installed.
        try {
            $courses  = model(CourseModel::class);
            $featured = $showFeatured ? $courses->featured(6) : [];
            $recent   = $showRecent
                ? $courses->recentlyPublished(6, array_map('intval', array_column($featured, 'id')))
                : [];
            $stats            = $courses->publicStats();
            $catalogAvailable = true;
        } catch (\Throwable $e) {
            log_message('error', 'Homepage courses could not be loaded: {message}', ['message' => $e->getMessage()]);
            $catalogAvailable = false;
        }

        return $this->render('web/home', [
            'activeNav'        => 'home',
            'home'             => $home,
            'heroTitle'        => (string) ($home['hero_title'] ?? ''),
            'heroSubtitle'     => (string) ($home['hero_subtitle'] ?? ''),
            'featured'         => $featured,
            'recent'           => $recent,
            'stats'            => $stats,
            'catalogAvailable' => $catalogAvailable,
            'showTestimonials' => ($home['home_show_testimonials'] ?? '1') === '1',
        ]);
    }
}
