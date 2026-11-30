<?php

namespace App\Twig;

use App\Entity\City;
use App\Service\ModeContext;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Aides d'affichage : mode courant, nom de ville et dates dans la langue de
 * l'interface. Les dates sont composées à partir des fichiers de traduction,
 * ce qui évite de dépendre de l'extension PHP « intl ».
 */
final class AppExtension extends AbstractExtension
{
    public function __construct(
        private readonly ModeContext $mode,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Tracés SVG (grille 24 × 24, trait `currentColor`). */
    private const ICONS = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'arrow' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 14.3c2.1.8 3.5 2.8 3.5 5.7"/>',
        'car' => '<path d="m5 11 1.6-4.2a2 2 0 0 1 1.9-1.3h7a2 2 0 0 1 1.9 1.3L19 11"/><rect x="3" y="11" width="18" height="6" rx="2"/><path d="M6 17v2M18 17v2M7 14h.01M17 14h.01"/>',
        'pin' => '<path d="M12 21s7-6.1 7-11.5a7 7 0 0 0-14 0C5 14.9 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'star' => '<path fill="currentColor" stroke="none" d="m12 2.8 2.8 5.8 6.4.9-4.6 4.5 1.1 6.300L12 17.300l-5.700 3 1.100-6.300-4.600-4.500 6.400-.900z"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.500 2.700 3.800 5.700 3.800 9s-1.300 6.300-3.800 9c-2.500-2.700-3.800-5.700-3.800-9S9.500 5.700 12 3z"/>',
        'shield' => '<path d="M12 3 4.500 6v6c0 4.400 3.100 7.800 7.500 9 4.400-1.200 7.500-4.600 7.500-9V6z"/><path d="m9 12 2.200 2.200L15.200 10"/>',
        'wallet' => '<path d="M3 8a3 3 0 0 1 3-3h12v3"/><rect x="3" y="8" width="18" height="12" rx="2"/><path d="M16.500 14h.01"/>',
        'route' => '<circle cx="6" cy="18" r="2.500"/><circle cx="18" cy="6" r="2.500"/><path d="M8.500 18H15a3.500 3.500 0 0 0 0-7H9a3.500 3.500 0 0 1 0-7h6.500"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'phone' => '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 8-4 4 4 4M6 12h9"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.500v.500"/>',
        'seat' => '<path d="M7 4v9a2 2 0 0 0 2 2h7a2 2 0 0 1 2 2v3"/><path d="M7 20v-3M7 9h6a2 2 0 0 1 2 2v4"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'swap' => '<path d="M4 8h14l-3-3M20 16H6l3 3"/>',
    ];

    public function getFunctions(): array
    {
        return [
            new TwigFunction('current_mode', $this->mode->get(...)),
            new TwigFunction('icon', $this->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('arrow', $this->arrow(...)),
        ];
    }

    /** Flèche « de … vers … » orientée dans le sens de lecture (→ en LTR, ← en arabe). */
    public function arrow(): string
    {
        return 'ar' === $this->getLocale() ? '←' : '→';
    }

    public function icon(string $name, string $class = ''): string
    {
        $paths = self::ICONS[$name] ?? throw new \InvalidArgumentException(sprintf('Unknown icon "%s".', $name));

        return sprintf(
            '<svg class="icon%s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
            '' === $class ? '' : ' '.htmlspecialchars($class, \ENT_QUOTES),
            $paths,
        );
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('city', $this->cityLabel(...)),
            new TwigFilter('day', $this->day(...)),
            new TwigFilter('day_long', $this->dayLong(...)),
            new TwigFilter('duration', $this->duration(...)),
            new TwigFilter('money', $this->money(...)),
        ];
    }

    public function cityLabel(?City $city): string
    {
        return null === $city ? '' : $city->getLabel($this->getLocale());
    }

    /** Ex. « lun. 2 déc. » */
    public function day(?\DateTimeInterface $date): string
    {
        if (null === $date) {
            return '';
        }

        return $this->translator->trans('date.format.short', [
            '%weekday%' => $this->translator->trans('date.weekday_short.'.$date->format('N')),
            '%day%' => $date->format('j'),
            '%month%' => $this->translator->trans('date.month_short.'.$date->format('n')),
        ]);
    }

    /** Ex. « lundi 2 décembre 2026 » */
    public function dayLong(?\DateTimeInterface $date): string
    {
        if (null === $date) {
            return '';
        }

        return $this->translator->trans('date.format.long', [
            '%weekday%' => $this->translator->trans('date.weekday.'.$date->format('N')),
            '%day%' => $date->format('j'),
            '%month%' => $this->translator->trans('date.month.'.$date->format('n')),
            '%year%' => $date->format('Y'),
        ]);
    }

    /** Durée en minutes → « 2 h 45 ». */
    public function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        if (0 === $hours) {
            return $this->translator->trans('date.duration.minutes', ['%minutes%' => $rest]);
        }

        return $this->translator->trans('date.duration.hours', [
            '%hours%' => $hours,
            '%minutes%' => str_pad((string) $rest, 2, '0', \STR_PAD_LEFT),
        ]);
    }

    public function money(int|float|null $amount): string
    {
        return $this->translator->trans('common.price', [
            '%amount%' => number_format((float) $amount, 0, ',', ' '),
        ]);
    }

    private function getLocale(): string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale() ?? 'fr';
    }
}
