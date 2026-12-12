<?php
namespace app\service;

/** 公告富文本白名单：保留排版，移除脚本、事件、危险 URL 和编辑器内部节点。 */
class HtmlSanitizer
{
    public static function clean($html)
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="onetool-notice">' . (string)$html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors(); libxml_use_internal_errors($previous);
        $allowed = ['p','br','strong','b','em','i','u','s','ul','ol','li','h1','h2','h3','h4','blockquote','a'];
        // 危险标签连同内容整体删除；其余非白名单标签仅提升其子节点（保留文本）
        $dropWhole = ['script','style','iframe','object','embed','link','meta','form','input','button','textarea','select','option','svg','math','base','frame','frameset'];
        $walk = function ($node) use (&$walk, $allowed, $dropWhole) {
            for ($child = $node->firstChild; $child; $child = $next) {
                $next = $child->nextSibling;
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    if (in_array(strtolower($child->nodeName), $dropWhole, true)) {
                        $node->removeChild($child); continue;
                    }
                    if (!in_array(strtolower($child->nodeName), $allowed, true)) {
                        while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                        $node->removeChild($child); continue;
                    }
                    // 先收集属性名再删除：迭代 DOMNamedNodeMap 时删除会漏掉相邻属性
                    $attrNames = [];
                    foreach ($child->attributes as $attr) $attrNames[] = $attr->nodeName;
                    foreach ($attrNames as $attrName) {
                        $name = strtolower($attrName);
                        $keep = $name === 'href' && strtolower($child->nodeName) === 'a' && preg_match('#^https://#i', (string)$child->getAttribute($attrName));
                        if (!$keep) $child->removeAttribute($attrName);
                    }
                    $walk($child);
                } elseif ($child->nodeType === XML_COMMENT_NODE) $node->removeChild($child);
            }
        };
        $root = $doc->getElementById('onetool-notice');
        if (!$root) return '';
        $walk($root);
        $out = '';
        foreach ($root->childNodes as $node) $out .= $doc->saveHTML($node);
        return $out;
    }
}
