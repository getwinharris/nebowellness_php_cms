User-agent: *
Disallow: /admin/
Disallow: /account/
Disallow: /api/
Disallow: /consultant/
Disallow: /cart
Disallow: /checkout
Disallow: /login
Disallow: /register
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /logout
Disallow: /recharge

Sitemap: <?= \App\Services\SeoService::publicUrl('/sitemap.xml') . "\n" ?>
