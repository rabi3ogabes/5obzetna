<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MovieController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SubscribeController;
use App\Http\Middleware\AdminLocale;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', HomeController::class)->name('home');
Route::get('/category/{slug}', [CategoryController::class, 'show'])->name('category.show');
Route::get('/watch/{slug}', [MovieController::class, 'show'])->name('movie.show');
Route::get('/watch/{slug}/{episode}', [MovieController::class, 'episode'])->name('episode.show');
Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:60,1')->name('search.suggest');
Route::get('/page/{slug}', [PageController::class, 'show'])->name('page.show');

Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:forms')->name('contact.store');
Route::post('/subscribe', [SubscribeController::class, 'store'])->middleware('throttle:forms')->name('subscribe');
Route::get('/unsubscribe/{token}', [SubscribeController::class, 'unsubscribeForm'])->name('unsubscribe');
Route::post('/unsubscribe/{token}', [SubscribeController::class, 'unsubscribe'])->middleware('throttle:forms')->name('unsubscribe.confirm');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap-pages.xml', [SitemapController::class, 'static'])->name('sitemap.static');
Route::get('/sitemap-categories.xml', [SitemapController::class, 'categories'])->name('sitemap.categories');
Route::get('/sitemap-movies-{page}.xml', [SitemapController::class, 'movies'])->whereNumber('page')->name('sitemap.movies');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/feed', [SitemapController::class, 'feed'])->name('feed');

/*
|--------------------------------------------------------------------------
| Admin panel (prefix configurable with ADMIN_PATH)
|--------------------------------------------------------------------------
*/
Route::prefix(config('site.admin_path'))->name('admin.')->middleware(AdminLocale::class)->group(function () {
    Route::get('/login', [Admin\AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [Admin\AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');

    Route::middleware('admin')->group(function () {
        Route::post('/logout', [Admin\AuthController::class, 'logout'])->name('logout');
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::get('/analytics', Admin\AnalyticsController::class)->name('analytics');

        Route::post('/movies/bulk', [Admin\MovieController::class, 'bulk'])->name('movies.bulk');
        Route::resource('movies', Admin\MovieController::class)->except('show');
        Route::resource('movies.episodes', Admin\EpisodeController::class)->except(['index', 'show']);
        Route::resource('categories', Admin\CategoryController::class)->except('show');
        Route::resource('pages', Admin\PageController::class)->except('show');

        Route::get('/messages', [Admin\MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/{message}', [Admin\MessageController::class, 'show'])->name('messages.show');
        Route::delete('/messages/{message}', [Admin\MessageController::class, 'destroy'])->name('messages.destroy');

        Route::get('/subscribers', [Admin\SubscriberController::class, 'index'])->name('subscribers.index');
        Route::get('/subscribers/export', [Admin\SubscriberController::class, 'export'])->name('subscribers.export');
        Route::patch('/subscribers/{subscriber}/toggle', [Admin\SubscriberController::class, 'toggle'])->name('subscribers.toggle');
        Route::delete('/subscribers/{subscriber}', [Admin\SubscriberController::class, 'destroy'])->name('subscribers.destroy');

        Route::resource('campaigns', Admin\CampaignController::class)->except('show');
        Route::post('/campaigns/{campaign}/test', [Admin\CampaignController::class, 'test'])->middleware('throttle:10,1')->name('campaigns.test');
        Route::post('/campaigns/{campaign}/send', [Admin\CampaignController::class, 'send'])->name('campaigns.send');

        Route::get('/import', [Admin\ImportController::class, 'index'])->name('import.index');
        Route::post('/import/discover', [Admin\ImportController::class, 'discover'])->middleware('throttle:20,1')->name('import.discover');
        Route::post('/import', [Admin\ImportController::class, 'store'])->middleware('throttle:20,1')->name('import.store');
        Route::post('/import/crawl', [Admin\ImportController::class, 'crawl'])->middleware('throttle:10,1')->name('import.crawl');
        Route::get('/import/crawl/{run}', [Admin\ImportController::class, 'crawlStatus'])->name('import.crawl.status');
        Route::post('/import/crawl/{run}/stop', [Admin\ImportController::class, 'crawlStop'])->name('import.crawl.stop');
        Route::post('/import/crawl/{run}/resume', [Admin\ImportController::class, 'crawlResume'])->name('import.crawl.resume');
        Route::post('/import/cancel', [Admin\ImportController::class, 'cancel'])->name('import.cancel');
        Route::post('/import/ai-fill', [Admin\ImportController::class, 'aiFill'])->middleware('throttle:10,1')->name('import.ai-fill');

        Route::get('/seo', [Admin\SeoController::class, 'index'])->name('seo.index');
        Route::post('/seo/scan', [Admin\SeoController::class, 'scanAll'])->middleware('throttle:5,1')->name('seo.scan');
        Route::get('/seo/{audit}', [Admin\SeoController::class, 'show'])->name('seo.show');
        Route::post('/seo/{audit}/rescan', [Admin\SeoController::class, 'rescan'])->name('seo.rescan');

        Route::get('/ai', [Admin\AiController::class, 'edit'])->name('ai.edit');
        Route::put('/ai', [Admin\AiController::class, 'update'])->name('ai.update');
        Route::post('/ai/test/{provider}', [Admin\AiController::class, 'test'])->whereIn('provider', ['claude', 'nano_banana'])->middleware('throttle:10,1')->name('ai.test');
        Route::post('/ai/text', [Admin\AiController::class, 'text'])->middleware('throttle:ai')->name('ai.text');
        Route::post('/ai/image', [Admin\AiController::class, 'image'])->middleware('throttle:ai')->name('ai.image');

        Route::get('/email', [Admin\EmailSettingsController::class, 'edit'])->name('email.edit');
        Route::put('/email', [Admin\EmailSettingsController::class, 'update'])->name('email.update');
        Route::post('/email/test', [Admin\EmailSettingsController::class, 'test'])->middleware('throttle:5,1')->name('email.test');
        Route::get('/settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [Admin\SettingController::class, 'update'])->name('settings.update');
        Route::get('/profile', [Admin\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [Admin\ProfileController::class, 'update'])->name('profile.update');
    });
});
