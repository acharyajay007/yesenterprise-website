<?php

namespace App\Services;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Validation\ValidationException;
use Sabberworm\CSS\CSSList\AtRuleBlockList;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Parsing\SourceException;
use Sabberworm\CSS\RuleSet\DeclarationBlock;
use Sabberworm\CSS\Settings;

class PageDesign
{
    public function sanitize(string $html, string $css): array
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', storage_path('framework/cache'));
        $config->set('HTML.Allowed', 'div[id|class|style],p[id|class|style],h1[id|class|style],h2[id|class|style],h3[id|class|style],h4[id|class|style],span[id|class|style],a[id|href|title|class|style],img[id|src|alt|width|height|class|style],ul[id|class|style],ol[id|class|style],li[id|class|style],strong,em,br,hr,table[id|class|style],tbody,tr,th,td,blockquote[id|class|style]');
        $config->set('URI.AllowedSchemes', ['https' => true, 'http' => true, 'mailto' => true, 'tel' => true]);
        $config->set('Attr.EnableID', true);
        $config->set('CSS.AllowedProperties', [
            'color', 'background-color', 'background-image', 'font-family', 'font-size', 'font-weight', 'font-style',
            'text-align', 'text-decoration', 'line-height', 'letter-spacing', 'width', 'height', 'min-width', 'max-width',
            'min-height', 'max-height', 'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
            'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border',
            'border-color', 'border-width', 'border-style', 'vertical-align', 'float', 'clear',
        ]);
        $definition = $config->getCSSDefinition();
        $definition->info['border-radius'] = new \HTMLPurifier_AttrDef_CSS_Multiple(new \HTMLPurifier_AttrDef_CSS_Length);
        $definition->info['display'] = new \HTMLPurifier_AttrDef_Enum(['block', 'inline', 'inline-block', 'flex', 'none', 'table', 'table-row', 'table-cell']);
        $definition->info['flex-direction'] = new \HTMLPurifier_AttrDef_Enum(['row', 'column', 'row-reverse', 'column-reverse']);
        $definition->info['flex-wrap'] = new \HTMLPurifier_AttrDef_Enum(['wrap', 'nowrap', 'wrap-reverse']);
        $definition->info['justify-content'] = new \HTMLPurifier_AttrDef_Enum(['flex-start', 'flex-end', 'center', 'space-between', 'space-around', 'space-evenly']);
        $definition->info['align-items'] = new \HTMLPurifier_AttrDef_Enum(['flex-start', 'flex-end', 'center', 'stretch', 'baseline']);
        $definition->info['gap'] = new \HTMLPurifier_AttrDef_CSS_Length;
        $purifier = new HTMLPurifier($config);
        $cleanHtml = $purifier->purify($html);
        try {
            $document = (new Parser($css, Settings::create()->beStrict()))->parse();
            $cleanCss = $this->rules($document->getContents(), $purifier);
        } catch (SourceException $error) {
            throw ValidationException::withMessages(['css' => 'Invalid stylesheet: '.$error->getMessage()]);
        }

        return ['html' => $cleanHtml, 'css' => $cleanCss];
    }

    private function rules(array $contents, HTMLPurifier $purifier): string
    {
        $css = '';
        foreach ($contents as $block) {
            if ($block instanceof AtRuleBlockList) {
                if ($block->atRuleName() !== 'media' || ! preg_match('/^(?:only\s+)?(?:screen\s+and\s+)?\((?:min|max)-width:\s*\d{1,4}px\)$/D', trim($block->atRuleArgs()))) {
                    throw ValidationException::withMessages(['css' => 'Only responsive min/max-width media rules are supported.']);
                }
                $css .= '@media '.$block->atRuleArgs().'{'.$this->rules($block->getContents(), $purifier).'}';

                continue;
            }
            if (! $block instanceof DeclarationBlock) {
                throw ValidationException::withMessages(['css' => 'Imports, fonts and executable CSS are not supported.']);
            }
            $selectors = [];
            foreach ($block->getSelectors() as $selector) {
                $value = (string) $selector;
                if (! preg_match('/^[a-zA-Z0-9_#.\s>+~:*()-]+$/D', $value) || str_contains($value, '--')) {
                    throw ValidationException::withMessages(['css' => 'Unsupported CSS selector.']);
                }
                $selectors[] = '#visual-page '.preg_replace('/^(?:body|html)(?:\s+|$)/', '', trim($value));
            }
            $declarations = '';
            foreach ($block->getRules() as $rule) {
                $value = (string) $rule->getValue();
                if (preg_match('/[<>]|expression|javascript|behavior|\\\\/i', $value)) {
                    throw ValidationException::withMessages(['css' => 'Unsafe stylesheet value.']);
                }
                $declarations .= $rule->getRule().':'.$value.';';
            }
            $clean = $purifier->purify('<span style="'.htmlspecialchars($declarations, ENT_QUOTES).'">style</span>');
            if (preg_match('/style="([^"]*)"/', $clean, $match)) {
                $css .= implode(',', $selectors).'{'.html_entity_decode($match[1], ENT_QUOTES).'}';
            }
        }

        return $css;
    }
}
