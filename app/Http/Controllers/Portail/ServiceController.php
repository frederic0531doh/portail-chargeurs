<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Models\ServiceStep;
use App\Support\PortailUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceController extends Controller
{
    /** Écran de l'espace chargeur pour chaque service ; à défaut, le tableau de bord. */
    private const SPACES = [
        'bsc' => ['app.bsc.index'],
        'dut' => ['app.dut.index'],
        'fret' => ['app.freight.index'],
        'geolocalisation' => ['app.convoys.index'],
        'parcs' => ['app.field.index', 'parcs'],
        'entrepot-sous-douane' => ['app.field.index', 'entrepot'],
        'transit' => ['app.field.index', 'transit'],
        'escorte' => ['app.field.index', 'escorte'],
        'sysanev' => ['app.card', '#sysanev'],
        'carte-chargeur' => ['app.card'],
        'seminaires' => ['app.seminars.index'],
        'observatoire' => ['app.card', '#observatoire'],
    ];

    /** Images de la maquette, tant que la fiche n'a pas la sienne (`cover_path`). */
    private const COVERS = [
        'bsc' => 'cranes', 'dut' => 'truck', 'fret' => 'truck', 'geolocalisation' => 'truck', 'parcs' => 'truck', 'escorte' => 'truck',
    ];

    public function index(): RedirectResponse
    {
        return redirect()->to(route('home').'/#services');
    }

    public function show(Request $request, Service $service, Catalog $catalog): View
    {
        abort_unless($service->is_published, 404);

        $service->load([
            'steps',
            'requirements',
            'faqs' => fn ($query) => $query->where('is_published', true),
            'documents' => fn ($query) => $query->where('is_published', true),
        ]);

        // Une rubrique encore attendue de l'OIC n'est pas affichée vide : elle est citée une seule fois dans la page.
        $provided = [
            'about' => Catalog::isProvided($service->body_fr),
            'audience' => Catalog::isProvided($service->audience_fr),
            'steps' => $service->steps->contains(fn (ServiceStep $step) => Catalog::isProvided($step->title_fr)),
            'requirements' => $service->requirements->contains(fn (ServiceRequirement $requirement) => Catalog::isProvided($requirement->label_fr)),
        ];

        return view('portail.services.show', [
            'service' => $service,
            'provided' => $provided,
            'missing' => array_keys($provided, false, true),
            'audience' => $this->audience((string) $service->t('audience')),
            'faqs' => $service->faqs->filter(fn (Faq $faq) => Catalog::isProvided($faq->question_fr))->values(),
            'documents' => $service->documents->filter($this->isAvailable(...)),
            'others' => $catalog->all()->where('category', $service->category)->whereNotIn('id', [$service->id]),
            'cover' => $this->cover($service),
            'visitor' => match (true) {
                $request->user() === null => 'guest',
                $request->user()->isShipper() => 'shipper',
                default => 'staff',
            },
            'actionUrl' => $this->actionUrl($request, $service),
        ]);
    }

    /** Téléchargement d'un document publié. Le fichier n'est jamais ouvert dans la page du portail. */
    public function document(Service $service, Document $document): StreamedResponse
    {
        abort_unless($service->is_published && $document->is_published && $this->isAvailable($document), 404);

        $extension = pathinfo($document->path, PATHINFO_EXTENSION);

        return Storage::disk('public')->download($document->path, rtrim(Str::slug($document->t('title')).'.'.$extension, '.'));
    }

    private function isAvailable(Document $document): bool
    {
        return filled($document->path) && Storage::disk('public')->exists($document->path);
    }

    /**
     * Adresse fixée ici, jamais par le visiteur. Pour un invité, l'espace renvoie à la connexion,
     * puis Laravel ramène à l'écran demandé.
     */
    private function actionUrl(Request $request, Service $service): string
    {
        if ($request->user() && ! $request->user()->isShipper()) {
            return PortailUrl::admin($request);
        }

        [$route, $parameter] = [...(self::SPACES[$service->slug] ?? ['app.dashboard']), null];

        return str_starts_with((string) $parameter, '#') ? route($route).$parameter : route($route, array_filter([$parameter]));
    }

    /**
     * Une énumération devient une liste de puces, comme dans la maquette ; un texte rédigé reste un paragraphe.
     *
     * @return list<string>|string
     */
    private function audience(string $text): array|string
    {
        if (preg_match('/[.;:\n]/u', $text)) {
            return $text;
        }

        // Séparateurs : les virgules hors crochets, et le début d'une mention entre crochets.
        return collect(preg_split('/\s*,(?![^\[]*\])\s*|\s+(?=\[)/u', $text, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $item) => str_starts_with($item, '[') ? '['.Str::ucfirst(Str::substr($item, 1)) : Str::ucfirst($item))
            ->values()->all();
    }

    /** @return array{url: string, alt: string} */
    private function cover(Service $service): array
    {
        if (filled($service->cover_path) && Storage::disk('public')->exists($service->cover_path)) {
            return ['url' => Storage::disk('public')->url($service->cover_path), 'alt' => ''];
        }

        $image = self::COVERS[$service->slug] ?? 'port';
        $files = ['cranes' => 'grues-terminal.jpg', 'truck' => 'corridor-camion.jpg', 'port' => 'port-abidjan-conteneurs.jpg'];

        return ['url' => asset('images/portail/'.$files[$image]), 'alt' => __('portail.service.covers.'.$image)];
    }
}
