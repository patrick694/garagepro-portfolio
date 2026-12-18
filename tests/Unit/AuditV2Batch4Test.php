<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

class AuditV2Batch4Test extends TestCase
{
    private function frontend(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/frontend/' . $rel);
    }

    // P1-11: geen directe fetch buiten api.js/auth.js (refresh-flow)
    public function testNoDirectFetchOutsideApiLayer(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/frontend/js/modules/*.js') ?: [];
        $files[] = dirname(__DIR__, 2) . '/frontend/js/ui.js';
        $files[] = dirname(__DIR__, 2) . '/frontend/js/app.js';
        $files[] = dirname(__DIR__, 2) . '/frontend/js/utils.js';
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression(
                '/(?<![\w.])fetch\(/',
                $code,
                basename($file) . ' gebruikt directe fetch buiten de refresh-flow'
            );
            if (str_contains($code, 'apiFetchRaw(')) {
                self::assertMatchesRegularExpression(
                    "/import \\{[^}]*apiFetchRaw[^}]*\\} from '[^']*api\\.js';/",
                    $code,
                    basename($file) . ' importeert apiFetchRaw niet'
                );
            }
        }
    }

    public function testApiFetchRawRefreshesOnce(): void
    {
        $code = $this->frontend('js/api.js');
        self::assertStringContainsString('export async function apiFetchRaw', $code);
        self::assertMatchesRegularExpression(
            '/apiFetchRaw.*?401.*?tryRefresh\(\).*?apiFetchRaw\(url, options, true\)/s',
            $code
        );
    }

    // P1-10: gebruiker-formulier enkele submit-route met dispatch
    public function testGebruikerFormSingleSubmitDispatch(): void
    {
        $html = $this->frontend('index.html');
        self::assertStringContainsString('data-action-submit="saveGebruiker"', $html);
        self::assertStringContainsString('<button type="submit" class="btn-p" id="ngb-btn">', $html);
        self::assertStringNotContainsString('id="ngb-btn" data-action-click', $html);

        $code = $this->frontend('js/modules/instellingen.js');
        self::assertStringContainsString('export async function saveGebruiker()', $code);
        self::assertStringContainsString('if (_editGebId) await saveEditGebruiker();', $code);
        self::assertStringContainsString('window.saveGebruiker = saveGebruiker;', $code);
        // Geen onclick-herbinding meer die met onsubmit kan dubbelen
        self::assertStringNotContainsString('btn.onclick = save', $code);
        // Nieuw openen reset edit-id, anders dispatcht create naar edit
        self::assertMatchesRegularExpression(
            '/function openNewGebruiker\(\) \{\s*_editGebId = null;/',
            $code
        );
    }
}
