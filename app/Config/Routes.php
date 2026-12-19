<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', static function () {
    if (session()->get('isLoggedIn')) {
        return session()->get('role') === 'admin'
            ? redirect()->to('/guru/dashboard')
            : redirect()->to('/siswa/dashboard');
    }

    return redirect()->to('/login');
});

// Halaman Autentikasi (Guest only)
$routes->group('', ['filter' => 'guest'], static function ($routes) {
    $routes->get('login', 'AuthController::login');
    $routes->post('login', 'AuthController::attemptLogin');
    $routes->get('register', 'AuthController::register');
    $routes->post('register', 'AuthController::attemptRegister');
});

// Logout (Authenticated only)
$routes->post('logout', 'AuthController::logout', ['filter' => 'auth']);

// Route khusus Guru / Admin (role: admin)
$routes->group('guru', ['filter' => ['auth', 'role:admin']], static function ($routes) {
    $routes->get('dashboard', 'Guru\DashboardController::index');
    $routes->get('labs', 'Guru\DashboardController::labs');
    $routes->get('labs/create', 'Guru\DashboardController::createLab');
    $routes->post('labs', 'Guru\DashboardController::storeLab');
    $routes->get('labs/(:num)/edit', 'Guru\DashboardController::editLab/$1');
    $routes->post('labs/(:num)/update', 'Guru\DashboardController::updateLab/$1');
    $routes->post('labs/(:num)/toggle', 'Guru\DashboardController::toggleLab/$1');
    $routes->post('labs/(:num)/delete', 'Guru\DashboardController::deleteLab/$1');
    $routes->get('submissions', 'Guru\DashboardController::submissions');
    $routes->get('submissions/export', 'Guru\DashboardController::exportCsv');
    $routes->get('submissions/(:num)', 'Guru\DashboardController::gradeSubmission/$1');
    $routes->post('submissions/(:num)/grade', 'Guru\DashboardController::saveGrade/$1');
    $routes->post('submissions/(:num)/autocheck', 'Guru\DashboardController::runAutoCheck/$1');
    $routes->get('settings', 'Guru\DashboardController::settings');
    $routes->post('settings', 'Guru\DashboardController::saveSettings');
});

// Route Manajemen Kelas & Akun Siswa (role: admin)
$routes->group('admin', ['filter' => ['auth', 'role:admin']], static function ($routes) {
    $routes->get('classes', 'Admin\ClassController::index');
    $routes->post('classes', 'Admin\ClassController::store');
    $routes->post('classes/(:num)/update', 'Admin\ClassController::update/$1');
    $routes->post('classes/(:num)/delete', 'Admin\ClassController::delete/$1');

    $routes->get('students', 'Admin\StudentController::index');
    $routes->post('students', 'Admin\StudentController::store');
    $routes->post('students/(:num)/update', 'Admin\StudentController::update/$1');
    $routes->post('students/(:num)/reset-password', 'Admin\StudentController::resetPassword/$1');
    $routes->post('students/(:num)/toggle-status', 'Admin\StudentController::toggleStatus/$1');
    $routes->get('students/template-csv', 'Admin\StudentController::templateCsv');
    $routes->post('students/import-csv', 'Admin\StudentController::importCsv');
});

// Route khusus Siswa (role: siswa)
$routes->group('siswa', ['filter' => ['auth', 'role:siswa']], static function ($routes) {
    $routes->get('dashboard', 'Siswa\DashboardController::index');
    $routes->get('lab/(:num)', 'Siswa\DashboardController::lab/$1');
    $routes->post('lab/(:num)/save', 'Siswa\DashboardController::saveConfig/$1');
    $routes->post('lab/(:num)/save-ajax', 'Siswa\DashboardController::saveConfigAjax/$1');
    $routes->post('lab/(:num)/reset-ajax', 'Siswa\DashboardController::resetLabAjax/$1');
    $routes->post('lab/(:num)/submit-ajax', 'Siswa\DashboardController::submitLabAjax/$1');
});

// REST / AJAX JSON API untuk konfigurasi Router (pemilik config atau admin)
$routes->group('api/router', ['filter' => 'auth'], static function ($routes) {
    $routes->get('load/(:num)', 'Api\RouterApiController::load/$1');
    $routes->post('save/(:num)', 'Api\RouterApiController::save/$1');
});
