<?php

use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TrainingController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Yearly open schedule: any topic, any date slot, any city/hotel.
Route::get('/jadwal', [ScheduleController::class, 'index'])->name('schedule.index');
// The topic catalog lives on the home page; the old /tema list became the portfolio.
Route::permanentRedirect('/tema', '/portofolio');
Route::get('/portofolio', [PortfolioController::class, 'index'])->name('portfolio');
// Topic detail pages were removed: old links open the home catalog, filtered to the topic's category.
Route::get('/tema/{slug}', function (string $slug) {
    $category = \App\Models\Topic::where('slug', $slug)->first()?->category;

    return redirect(route('home', array_filter(['kategori' => $category?->slug])).'#topics', 301);
});
// Registration for the open schedule happens over WhatsApp; the old form URL sends visitors there.
Route::get('/daftar', fn () => redirect()->away(daftar_link()));

// Concrete classes (formed from registrations or created by admin).
Route::get('/kegiatan', [TrainingController::class, 'index'])->name('trainings.index');
Route::get('/kalender', [TrainingController::class, 'calendar'])->name('trainings.calendar');
Route::get('/kegiatan/{training}', [TrainingController::class, 'show'])->name('trainings.show');
Route::get('/kegiatan/{training}/undangan.pdf', [TrainingController::class, 'invitation'])->name('trainings.invitation');

Route::get('/kegiatan/{training}/daftar', [RegistrationController::class, 'create'])->name('registrations.create');
Route::post('/kegiatan/{training}/daftar', [RegistrationController::class, 'store'])->middleware('throttle:10,1')->name('registrations.store');
Route::get('/pendaftaran/{code}', [RegistrationController::class, 'show'])->name('registrations.show');
Route::post('/pendaftaran/{code}/bukti-bayar', [RegistrationController::class, 'uploadProof'])->middleware('throttle:6,1')->name('registrations.proof');
Route::get('/pendaftaran/{code}/invoice.pdf', [RegistrationController::class, 'invoice'])->name('registrations.invoice');
Route::get('/pendaftaran/{code}/kuitansi.pdf', [RegistrationController::class, 'receipt'])->name('registrations.receipt');

Route::get('/materi-bimtek', [PostController::class, 'index'])->name('posts.index');
Route::get('/materi-bimtek/{post}', [PostController::class, 'show'])->name('posts.show');
// Former address of this section ("Berita"): keep shared links and search results working.
Route::get('/berita/{path?}', function (\Illuminate\Http\Request $request, ?string $path = null) {
    $query = $request->getQueryString();

    return redirect('/materi-bimtek'.($path ? '/'.$path : '').($query ? '?'.$query : ''), 301);
})->where('path', '.*');

Route::get('/galeri', [GalleryController::class, 'index'])->name('galleries.index');
Route::get('/galeri/{gallery}', [GalleryController::class, 'show'])->name('galleries.show');

Route::get('/sertifikat', [CertificateController::class, 'index'])->middleware('throttle:30,1')->name('certificates.index');
Route::get('/sertifikat/{code}/unduh', [CertificateController::class, 'download'])->middleware('throttle:30,1')->name('certificates.download');

Route::get('/kontak', [ContactController::class, 'contact'])->name('contact');
Route::permanentRedirect('/in-house-training', '/kontak');
Route::post('/kontak', [ContactController::class, 'storeContact'])->middleware('throttle:5,1')->name('contact.store');

Route::get('/faq', [PageController::class, 'faq'])->name('faq');
Route::get('/cari', [PageController::class, 'search'])->name('search');
Route::get('/halaman/{page}', [PageController::class, 'show'])->name('pages.show');
Route::get('/tentang-kami', [PageController::class, 'about'])->name('about');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/{file}', \App\Http\Controllers\FaviconController::class)
    ->whereIn('file', array_keys(\App\Http\Controllers\FaviconController::SIZES))->name('favicon');
Route::get('/og-image.png', [SeoController::class, 'ogImage'])->name('og.default');
