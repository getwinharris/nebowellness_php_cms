<?php
namespace App\Controllers;

use App\Services\{ProductService,CategoryService,PublicDiscoveryService,RateLimiter};

final class ApiController extends BaseController {
    public function __construct(private ?RateLimiter $readLimiter = null) {}

    public function siteIdentity(): void { $this->publicRead('published_site_identity'); }
    public function searchClinic(): void { $this->publicRead('search_clinic_knowledge'); }
    public function searchArticles(): void { $this->publicRead('search_articles'); }
    public function programmes(): void { $this->publicRead('published_programmes'); }
    public function programmeDetail(string $slug): void { $this->publicRead('published_programme_detail', ['slug'=>$slug]); }
    public function programmeForm(string $slug): void { $this->publicRead('published_programme_form', ['slug'=>$slug]); }
    public function practitioners(): void { $this->publicRead('published_practitioners'); }
    public function consultationFees(): void { $this->publicRead('published_consultation_fees'); }

    private function publicRead(string $name, array $arguments = []): void {
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        try {
            $key = 'public-read:'.hash('sha256',(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
            if (!($this->readLimiter ?? new RateLimiter())->consume($key,60,60)) {
                header('Retry-After: 60');
                $this->jsonResponse(['error'=>'Too many requests'],429);
            }
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $search = in_array($name, ['search_clinic_knowledge','search_articles'], true);
            if ($search && preg_match('/^query=([^&;]+)$/D', $query, $match) && !preg_match('/%(?![0-9a-f]{2})/i',$query)) {
                $arguments = ['query'=>urldecode($match[1])];
            }
            if (($search ? !isset($arguments['query']) : ($_GET !== [] || $query !== '')) || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                $this->jsonResponse(['error'=>'Invalid parameter or unexpected query'],400);
            }
            $result = PublicDiscoveryService::readRegistry()->invoke($name,$arguments);
            if (!isset($result['error'])) $this->jsonResponse($result);
            [$status,$message] = match ($result['code'] ?? '') {
                'ability_invalid_input'=>[400,'Invalid parameter or unexpected query'],
                'ability_not_available','ability_not_found'=>[404,'Read unavailable or programme not found'],
                default=>[503,'Published information temporarily unavailable'],
            };
            $this->jsonResponse(['error'=>$message],$status);
        } catch (\Throwable $error) {
            error_log('Public read unavailable: '.get_class($error));
            $this->jsonResponse(['error'=>'Published information temporarily unavailable'],503);
        }
    }

    public function releaseIdentity(): void {
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        [$status,$data]=(new \App\Services\ReleaseIdentityService())->inspect($_GET['sha']??null,$_GET['fingerprint']??null);
        $this->jsonResponse($data,$status);
    }

    public function index(): void {
        $this->jsonResponse(['success'=>true, 'contract'=>'/openapi.json',
            'endpoints'=>array_keys(PublicDiscoveryService::readOperations())]);
    }

    public function shop(): void {
        $this->requireModule('shop');
        $service = new ProductService();
        // The public API is a storefront surface: hidden products stay out of it.
        $products = $service->visible();
        $categories = (new CategoryService())->all();
        $this->jsonResponse(['success' => true, 'products' => $products, 'categories' => $categories]);
    }

    public function categories(): void {
        $this->requireModule('shop');
        $categories = (new CategoryService())->all();
        $this->jsonResponse(['success' => true, 'categories' => $categories]);
    }

    public function product(string $slug): void {
        $this->requireModule('shop');
        $service = new ProductService();
        $products = $service->visible();
        $product = null;
        foreach ($products as $p) {
            if (($p['slug'] ?? '') === $slug) { $product = $p; break; }
        }
        if ($product === null) {
            $this->jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
            return;
        }
        $this->jsonResponse(['success' => true, 'product' => $product]);
    }

    public function temples(): void {
        $this->jsonResponse(['success' => false, 'error' => 'This endpoint has been retired.'], 410);
    }
}
