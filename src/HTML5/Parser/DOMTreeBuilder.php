<?php

namespace Masterminds\HTML5\Parser;

use Masterminds\HTML5\Elements;
use Masterminds\HTML5\InstructionProcessor;

/**
 * Create an HTML5 DOM tree from events.
 *
 * This attempts to create a DOM from events emitted by a parser. This
 * attempts (but does not guarantee) to up-convert older HTML documents
 * to HTML5. It does this by applying HTML5's rules, but it will not
 * change the architecture of the document itself.
 *
 * Many of the error correction and quirks features suggested in the specification
 * are implemented herein; however, not all of them are. Since we do not
 * assume a graphical user agent, no presentation-specific logic is conducted
 * during tree building.
 *
 * FIXME: The present tree builder does not exactly follow the state machine rules
 * for insert modes as outlined in the HTML5 spec. The processor needs to be
 * re-written to accomodate this. See, for example, the Go language HTML5
 * parser.
 */
class DOMTreeBuilder implements EventHandler
{
    /**
     * Defined in http://www.w3.org/TR/html51/infrastructure.html#html-namespace-0.
     */
    const NAMESPACE_HTML = 'http://www.w3.org/1999/xhtml';

    const NAMESPACE_MATHML = 'http://www.w3.org/1998/Math/MathML';

    const NAMESPACE_SVG = 'http://www.w3.org/2000/svg';

    const NAMESPACE_XLINK = 'http://www.w3.org/1999/xlink';

    const NAMESPACE_XML = 'http://www.w3.org/XML/1998/namespace';

    const NAMESPACE_XMLNS = 'http://www.w3.org/2000/xmlns/';

    const OPT_DISABLE_HTML_NS = 'disable_html_ns';

    const OPT_TARGET_DOC = 'target_document';

    const OPT_IMPLICIT_NS = 'implicit_namespaces';

    /*
     * Keys of the $nsStack entries which describe the content being parsed. They hold a space,
     * so they cannot clash with a namespace prefix.
     */

    // The namespace of the surrounding SVG or MathML content, unset or null in HTML content
    private const FOREIGN_CONTENT = ' foreign';

    // The MathML text integration point whose content is being parsed
    private const TEXT_INTEGRATION_POINT = ' text';

    /**
     * Holds the HTML5 element names that causes a namespace switch.
     *
     * @var array
     */
    protected $nsRoots = array(
        'html' => self::NAMESPACE_HTML,
        'svg' => self::NAMESPACE_SVG,
        'math' => self::NAMESPACE_MATHML,
    );

    /**
     * Holds the always available namespaces (which does not require the XMLNS declaration).
     *
     * @var array
     */
    protected $implicitNamespaces = array(
        'xml' => self::NAMESPACE_XML,
        'xmlns' => self::NAMESPACE_XMLNS,
        'xlink' => self::NAMESPACE_XLINK,
    );

    // How deeply elements may be nested, 0 for no limit
    private int $maxDepth;

    // The last element whose depth was measured, so it is not walked up to the root every time
    private ?\DOMNode $measured = null;

    private int $measuredDepth = 0;

    /**
     * Holds a stack of currently active namespaces.
     *
     * @var array
     */
    protected $nsStack = array();

    /**
     * Holds the number of namespaces declared by a node.
     *
     * @var array
     */
    protected $pushes = array();

    /**
     * Defined in 8.2.5.
     */
    const IM_INITIAL = 0;

    const IM_BEFORE_HTML = 1;

    const IM_BEFORE_HEAD = 2;

    const IM_IN_HEAD = 3;

    const IM_IN_HEAD_NOSCRIPT = 4;

    const IM_AFTER_HEAD = 5;

    const IM_IN_BODY = 6;

    const IM_TEXT = 7;

    const IM_IN_TABLE = 8;

    const IM_IN_TABLE_TEXT = 9;

    const IM_IN_CAPTION = 10;

    const IM_IN_COLUMN_GROUP = 11;

    const IM_IN_TABLE_BODY = 12;

    const IM_IN_ROW = 13;

    const IM_IN_CELL = 14;

    const IM_IN_SELECT = 15;

    const IM_IN_SELECT_IN_TABLE = 16;

    const IM_AFTER_BODY = 17;

    const IM_IN_FRAMESET = 18;

    const IM_AFTER_FRAMESET = 19;

    const IM_AFTER_AFTER_BODY = 20;

    const IM_AFTER_AFTER_FRAMESET = 21;

    const IM_IN_SVG = 22;

    const IM_IN_MATHML = 23;

    protected $options = array();

    protected $stack = array();

    protected $current; // Pointer in the tag hierarchy.
    protected $rules;
    protected $doc;

    protected $frag;

    protected $processor;

    protected $insertMode = 0;

    /**
     * Track if we are in an element that allows only inline child nodes.
     *
     * @var string|null
     */
    protected $onlyInline;

    /**
     * Quirks mode is enabled by default.
     * Any document that is missing the DT will be considered to be in quirks mode.
     */
    protected $quirks = true;

    protected $errors = array();

    /**
     * The number of open elements per tag name, from $openTagsFrom up to the root.
     *
     * Elements opened below $openTagsFrom are counted by autoclose() when needed.
     *
     * @var array<string, int>
     */
    private array $openTags = array();

    /**
     * Whether each open AUTOCLOSE_P element is a <p>, from the root down to $openTagsFrom.
     *
     * @var bool[]
     */
    private array $openAutocloseP = array();

    private ?\DOMNode $openTagsFrom = null;

    // The <head> and <body> children of <html>, never set when parsing a fragment
    private ?\DOMElement $headElement = null;

    private ?\DOMElement $bodyElement = null;

    public function __construct($isFragment = false, array $options = array())
    {
        $this->options = $options;

        if (isset($options[self::OPT_TARGET_DOC])) {
            $this->doc = $options[self::OPT_TARGET_DOC];
        } else {
            $impl = new \DOMImplementation();
            // XXX:
            // Create the doctype. For now, we are always creating HTML5
            // documents, and attempting to up-convert any older DTDs to HTML5.
            $dt = $impl->createDocumentType('html');
            // $this->doc = \DOMImplementation::createDocument(NULL, 'html', $dt);
            $this->doc = $impl->createDocument(null, '', $dt);
            $this->doc->encoding = !empty($options['encoding']) ? $options['encoding'] : 'UTF-8';
        }

        $this->errors = array();

        // The <html> and <body> elements and their content need three levels
        $maxDepth = (int) ($options['max_nesting_depth'] ?? 512);
        $this->maxDepth = $maxDepth > 0 ? max(3, $maxDepth) : 0;

        $this->current = $this->doc; // ->documentElement;

        // Create a rules engine for tags.
        $this->rules = new TreeBuildingRules();

        $implicitNS = array();
        if (isset($this->options[self::OPT_IMPLICIT_NS])) {
            $implicitNS = $this->options[self::OPT_IMPLICIT_NS];
        } elseif (isset($this->options['implicitNamespaces'])) {
            $implicitNS = $this->options['implicitNamespaces'];
        }

        // Fill $nsStack with the defalut HTML5 namespaces, plus the "implicitNamespaces" array taken form $options
        array_unshift($this->nsStack, $implicitNS + array('' => self::NAMESPACE_HTML) + $this->implicitNamespaces);

        if ($isFragment) {
            $this->insertMode = static::IM_IN_BODY;
            $this->frag = $this->doc->createDocumentFragment();
            $this->current = $this->frag;
        }
    }

    /**
     * Get the document.
     */
    public function document()
    {
        return $this->doc;
    }

    /**
     * Get the DOM fragment for the body.
     *
     * This returns a DOMNodeList because a fragment may have zero or more
     * DOMNodes at its root.
     *
     * @see http://www.w3.org/TR/2012/CR-html5-20121217/syntax.html#concept-frag-parse-context
     *
     * @return \DOMDocumentFragment
     */
    public function fragment()
    {
        return $this->frag;
    }

    /**
     * Provide an instruction processor.
     *
     * This is used for handling Processor Instructions as they are
     * inserted. If omitted, PI's are inserted directly into the DOM tree.
     */
    public function setInstructionProcessor(InstructionProcessor $proc)
    {
        $this->processor = $proc;
    }

    public function doctype($name, $idType = 0, $id = null, $quirks = false)
    {
        // This is used solely for setting quirks mode. Currently we don't
        // try to preserve the inbound DT. We convert it to HTML5.
        $this->quirks = $quirks;

        if ($this->insertMode > static::IM_INITIAL) {
            $this->parseError('Illegal placement of DOCTYPE tag. Ignoring: ' . $name);

            return;
        }

        $this->insertMode = static::IM_BEFORE_HTML;
    }

    /**
     * Process the start tag.
     *
     * @todo - XMLNS namespace handling (we need to parse, even if it's not valid)
     *       - XLink, MathML and SVG namespace handling
     *       - Omission rules: 8.1.2.4 Optional tags
     *
     * @param string $name
     * @param array  $attributes
     * @param bool   $selfClosing
     *
     * @return int
     */
    public function startTag($name, $attributes = array(), $selfClosing = false)
    {
        $lname = $this->normalizeTagName($name);

        // Make sure we have an html element.
        if (!$this->doc->documentElement && 'html' !== $name && !$this->frag) {
            $this->startTag('html');
        }

        // Set quirks mode if we're at IM_INITIAL with no doctype.
        if ($this->insertMode === static::IM_INITIAL) {
            $this->quirks = true;
            $this->parseError('No DOCTYPE specified.');
        }

        $foreign = $this->foreignContent();
        if (null !== $foreign && Elements::isForeignContentBreakout(strtolower($name), $attributes)) {
            $this->closeForeignContent();
            $foreign = $this->foreignContent();
        }

        // A document has a single <head> and <body>. Another <body> only adds its missing attributes.
        if ('body' === $name && $this->bodyElement) {
            $this->parseError('Unexpected body tag outside of body context.');
            $missing = array();
            foreach ($attributes as $aName => $aVal) {
                if (!$this->bodyElement->hasAttribute((string) $aName)) {
                    $missing[$aName] = $aVal;
                }
            }
            $this->setAttributes($this->bodyElement, $name, $missing);

            return 0;
        }
        if ('head' === $name && ($this->headElement || $this->bodyElement)) {
            $this->parseError('Unexpected head tag outside of head context.');

            return 0;
        }

        // Anything but head content closes a <head> whose end tag was omitted
        if ($this->isInHead() && !in_array($name, array(
            'html', 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'noscript',
            'script', 'style', 'template', 'title',
        ), true)) {
            $this->endTag('head');
        }

        // After </head>, anything but head content opens the body
        if (static::IM_AFTER_HEAD === $this->insertMode && $this->isBodyMissing() && !in_array($name, array(
            'html', 'head', 'body', 'frameset', 'base', 'basefont', 'bgsound', 'link', 'meta',
            'noframes', 'script', 'style', 'template', 'title',
        ), true)) {
            $this->implyBody();
        }

        // SPECIAL TAG HANDLING:
        // Spec says do this, and "don't ask."
        // find the spec where this is defined... looks problematic
        if ('image' === $name && null === $foreign) {
            $name = $lname = 'img';
        }

        // Autoclose p tags where appropriate.
        if ($this->insertMode >= static::IM_IN_BODY && Elements::isA($name, Elements::AUTOCLOSE_P)) {
            $this->autoclose('p');
        }

        // Set insert mode:
        switch ($name) {
            case 'html':
                // A stray <html> after the head or body must not restart the document
                if (!$this->headElement && !$this->bodyElement) {
                    $this->insertMode = static::IM_BEFORE_HEAD;
                }
                break;
            case 'head':
                if ($this->insertMode > static::IM_BEFORE_HEAD) {
                    $this->parseError('Unexpected head tag outside of head context.');
                } else {
                    $this->insertMode = static::IM_IN_HEAD;
                }
                break;
            case 'body':
                $this->insertMode = static::IM_IN_BODY;
                break;
            case 'svg':
                $this->insertMode = static::IM_IN_SVG;
                break;
            case 'math':
                $this->insertMode = static::IM_IN_MATHML;
                break;
            case 'noscript':
                if ($this->insertMode === static::IM_IN_HEAD) {
                    $this->insertMode = static::IM_IN_HEAD_NOSCRIPT;
                }
                break;
        }

        // Special case handling for SVG.
        if ($this->insertMode === static::IM_IN_SVG) {
            $lname = Elements::normalizeSvgElement($lname);
        }

        if ($this->onlyInline && Elements::isA($lname, Elements::BLOCK_TAG)) {
            $this->autoclose($this->onlyInline);
            $this->onlyInline = null;
        }

        // some elements as table related tags might have optional end tags that force us to auto close multiple tags
        // https://www.w3.org/TR/html401/struct/tables.html
        if ($this->current instanceof \DOMElement && isset(Elements::$optionalEndElementsParentsToClose[$lname])) {
            foreach (Elements::$optionalEndElementsParentsToClose[$lname] as $parentElName) {
                if ($this->current instanceof \DOMElement && $this->current->tagName === $parentElName) {
                    $this->autoclose($parentElName);
                }
            }
        }

        // At the maximum depth, close elements so the new one does not nest any deeper
        $throwOnMaxDepth = !empty($this->options['throw_on_max_nesting_depth']);
        while (!$throwOnMaxDepth && $this->maxDepth && $this->depth() >= $this->maxDepth) {
            $this->closeCurrent();
        }

        $pushes = 0;
        // The autoclosing above may have left the SVG or MathML content
        $foreign = $this->foreignContent();
        // <mglyph> and <malignmark> stay MathML elements in a text integration point
        $isMathMlGlyph = ('mglyph' === $lname || 'malignmark' === $lname)
            && isset($this->nsStack[0][self::TEXT_INTEGRATION_POINT])
            && $this->nsStack[0][self::TEXT_INTEGRATION_POINT] === $this->current;

        // when we found a tag thats appears inside $nsRoots, we have to switch the defalut namespace.
        // In SVG and MathML content only an <svg> directly inside <annotation-xml> does.
        $root = $isMathMlGlyph ? 'math' : $lname;
        if (isset($this->nsRoots[$root]) && (null === $foreign || ('svg' === $root && self::NAMESPACE_MATHML === $foreign
            && $this->current instanceof \DOMElement && 'annotation-xml' === $this->current->tagName))) {
            $foreign = 'html' === $root ? null : $this->nsRoots[$root];
            if ($this->nsStack[0][''] !== $this->nsRoots[$root] || null !== $foreign) {
                array_unshift($this->nsStack, array(
                    '' => $this->nsRoots[$root],
                    self::FOREIGN_CONTENT => $foreign,
                ) + $this->nsStack[0]);
                ++$pushes;
            }
        }
        $needsWorkaround = false;
        if (isset($this->options['xmlNamespaces']) && $this->options['xmlNamespaces']) {
            // when xmlNamespaces is true a and we found a 'xmlns' or 'xmlns:*' attribute, we should add a new item to the $nsStack
            foreach ($attributes as $aName => $aVal) {
                if ('xmlns' === $aName) {
                    $needsWorkaround = $aVal;
                    array_unshift($this->nsStack, array(
                        '' => $aVal,
                    ) + $this->nsStack[0]);
                    ++$pushes;
                } elseif ('xmlns' === (($pos = strpos($aName, ':')) ? substr($aName, 0, $pos) : '')) {
                    array_unshift($this->nsStack, array(
                        substr($aName, $pos + 1) => $aVal,
                    ) + $this->nsStack[0]);
                    ++$pushes;
                }
            }
        }

        try {
            $prefix = ($pos = strpos($lname, ':')) ? substr($lname, 0, $pos) : '';

            if (false !== $needsWorkaround) {
                $xml = "<$lname xmlns=\"" . htmlspecialchars($needsWorkaround, ENT_QUOTES | ENT_XML1, 'UTF-8') . '" ' . (strlen($prefix) && isset($this->nsStack[0][$prefix]) ? ("xmlns:$prefix=\"" . htmlspecialchars($this->nsStack[0][$prefix], ENT_QUOTES | ENT_XML1, 'UTF-8') . '"') : '') . '/>';

                $frag = new \DOMDocument('1.0', 'UTF-8');
                $previous = libxml_use_internal_errors(true);
                try {
                    $loaded = $frag->loadXML($xml);
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($previous);
                }
                if (!$loaded || null === $frag->documentElement) {
                    throw new \DOMException('Invalid namespace declaration');
                }

                $ele = $this->doc->importNode($frag->documentElement, true);
            } else {
                if (!isset($this->nsStack[0][$prefix]) || ('' === $prefix && isset($this->options[self::OPT_DISABLE_HTML_NS]) && $this->options[self::OPT_DISABLE_HTML_NS])) {
                    $ele = $this->doc->createElement($lname);
                } else {
                    $ele = $this->doc->createElementNS($this->nsStack[0][$prefix], $lname);
                }
            }
        } catch (\DOMException $e) {
            $this->parseError("Illegal tag name or namespace: <$lname>. Replaced with <invalid>.");
            $ele = $this->doc->createElement('invalid');
        }

        if (Elements::isA($lname, Elements::BLOCK_ONLY_INLINE)) {
            $this->onlyInline = $lname;
        }

        // The children of an integration point are HTML, the element itself is not
        if (null !== $foreign && Elements::isHtmlIntegrationPoint(
            self::NAMESPACE_SVG === $foreign, $lname, isset($attributes['encoding']) ? $attributes['encoding'] : null
        )) {
            $content = array(
                '' => self::NAMESPACE_HTML,
                self::FOREIGN_CONTENT => null,
            );
            if (self::NAMESPACE_MATHML === $foreign && Elements::isMathMlTextIntegrationPoint($lname)) {
                $content[self::TEXT_INTEGRATION_POINT] = $ele;
            }
            array_unshift($this->nsStack, $content + $this->nsStack[0]);
            ++$pushes;
        }

        // When we add some namespacess, we have to track them. Later, when "endElement" is invoked, we have to remove them.
        // When we are on a void tag, we do not need to care about namesapce nesting.
        if ($pushes > 0 && !Elements::isA($name, Elements::VOID_TAG)) {
            // PHP tends to free the memory used by DOM,
            // to avoid spl_object_id collisions we have to avoid garbage collection of $ele storing it into $pushes
            // see https://bugs.php.net/bug.php?id=67459
            $this->pushes[spl_object_id($ele)] = array($pushes, $ele);
        }

        $this->setAttributes($ele, $name, $attributes);

        $parent = $this->current;
        if ($this->frag !== $this->current && $this->rules->hasRules($name)) {
            // Some elements have special processing rules. Handle those separately.
            $this->current = $this->rules->evaluate($ele, $this->current);
        } else {
            // Otherwise, it's a standard element.
            $this->current->appendChild($ele);

            if (!Elements::isA($name, Elements::VOID_TAG)) {
                $this->current = $ele;
            }

            // Self-closing tags should only be respected on foreign elements
            // (and are implied on void elements)
            // See: https://www.w3.org/TR/html5/syntax.html#start-tags
            if (null === $foreign && Elements::isHtml5Element($name)) {
                $selfClosing = false;
            }
        }

        // Checked once the element is in place, as it may have closed its parent. A void one is not $current
        if ($throwOnMaxDepth && $this->maxDepth && $this->depth() + ($ele === $this->current ? 0 : 1) > $this->maxDepth) {
            throw new \OverflowException('Maximum nesting depth of ' . $this->maxDepth . ' exceeded');
        }

        // TreeBuildingRules may have closed $parent, its namespaces sit below the ones of $ele
        if ($ele->parentNode !== $parent && isset($this->pushes[$cid = spl_object_id($parent)])) {
            array_splice($this->nsStack, $pushes, $this->pushes[$cid][0]);
            unset($this->pushes[$cid]);
        }

        if ($ele->parentNode && $ele->parentNode === $this->doc->documentElement) {
            if ('head' === $name) {
                $this->headElement = $ele;
            } elseif ('body' === $name) {
                $this->bodyElement = $ele;
            }
        }

        if ($parent === $this->openTagsFrom && $ele->parentNode !== $parent) {
            // TreeBuildingRules closed $parent
            $this->forgetOpenTag($parent->tagName);
            $this->openTagsFrom = $ele->parentNode;
        }

        // This is sort of a last-ditch attempt to correct for cases where no head/body
        // elements are provided.
        if ($this->insertMode <= static::IM_BEFORE_HEAD && 'head' !== $name && 'html' !== $name) {
            $this->insertMode = static::IM_IN_BODY;
        }

        // When we are on a void tag, we do not need to care about namesapce nesting,
        // but we have to remove the namespaces pushed to $nsStack.
        if ($pushes > 0 && Elements::isA($name, Elements::VOID_TAG)) {
            // remove the namespaced definded by current node
            for ($i = 0; $i < $pushes; ++$i) {
                array_shift($this->nsStack);
            }
        }

        if ($selfClosing) {
            $this->endTag($name);
        }

        // Return the element mask, which the tokenizer can then use to set
        // various processing rules.
        $mask = Elements::element($name);

        // SVG and MathML elements have no raw text: <style> in <svg> holds markup
        return null === $foreign ? $mask : $mask & ~(Elements::TEXT_RAW | Elements::TEXT_RCDATA);
    }

    public function endTag($name)
    {
        $lname = $this->normalizeTagName($name);

        // Special case within 12.2.6.4.7: An end tag whose tag name is "br" should be treated as an opening tag
        if ('br' === $name) {
            $this->parseError('Closing tag encountered for void element br.');

            $this->startTag('br');
        }
        // Ignore closing tags for other unary elements.
        elseif (Elements::isA($name, Elements::VOID_TAG)) {
            return;
        }

        if ($this->insertMode <= static::IM_BEFORE_HTML) {
            // 8.2.5.4.2
            if (in_array($name, array(
                'html',
                'br',
                'head',
                'title',
            ))) {
                $this->startTag('html');
                $this->endTag($name);
                $this->insertMode = static::IM_BEFORE_HEAD;

                return;
            }

            // Ignore the tag.
            $this->parseError('Illegal closing tag at global scope.');

            return;
        }

        // Special case handling for SVG.
        if ($this->insertMode === static::IM_IN_SVG) {
            $lname = Elements::normalizeSvgElement($lname);
        }

        // XXX: HTML has no parent. What do we do, though,
        // if this element appears in the wrong place?
        if ('html' === $lname) {
            return;
        }

        if (!$this->autoclose($lname)) {
            $this->parseError('Could not find closing tag for ' . $lname);
        }

        switch ($lname) {
            case 'head':
                if ($this->insertMode <= static::IM_AFTER_HEAD) {
                    $this->insertMode = static::IM_AFTER_HEAD;
                } else {
                    $this->parseError('Closing head tag encountered but not in head context.');
                }
                break;
            case 'body':
                $this->insertMode = static::IM_AFTER_BODY;
                break;
            case 'svg':
            case 'mathml':
                $this->insertMode = static::IM_IN_BODY;
                break;
            case 'template':
                // The template contents may have changed the insert mode
                if ($this->isInHead()) {
                    $this->insertMode = static::IM_IN_HEAD;
                } elseif ($this->headElement && $this->isBodyMissing()) {
                    $this->insertMode = static::IM_AFTER_HEAD;
                }
                break;
        }
    }

    public function comment($cdata)
    {
        // TODO: Need to handle case where comment appears outside of the HTML tag.
        $node = $this->doc->createComment($cdata);
        $this->current->appendChild($node);
    }

    public function text($data)
    {
        // Text closes a <head> whose end tag was omitted, the whitespace before it stays in there
        if ($this->isInHead()) {
            $rest = ltrim($data, " \t\n\r\f");
            if ('' !== $rest) {
                if ($rest !== $data) {
                    $space = substr($data, 0, -strlen($rest));
                    $this->current->appendChild($this->doc->createTextNode($space));
                }
                $this->endTag('head');
                $data = $rest;
            }
        }

        // https://html.spec.whatwg.org/multipage/parsing.html#the-before-head-insertion-mode
        $beforeHead = $this->insertMode < static::IM_IN_HEAD;
        if ($beforeHead || static::IM_AFTER_HEAD === $this->insertMode) {
            // Whitespace neither opens the body nor, before the head, is kept
            $rest = ltrim($data, " \t\n\r\f");
            if ('' !== $rest && $this->isBodyMissing()) {
                if (!$beforeHead && $rest !== $data) {
                    $space = substr($data, 0, -strlen($rest));
                    $this->current->appendChild($this->doc->createTextNode($space));
                }
                $this->implyBody();
                $data = $rest;
            } elseif ($beforeHead) {
                if ('' !== $rest) {
                    $this->parseError('Unexpected text. Ignoring: ' . $rest);
                }

                return;
            }
        }

        // A newline right after a <pre>, <listing> or <textarea> tag only makes the markup easier to read.
        if ("\n" === substr($data, 0, 1) && $this->insertMode < static::IM_IN_SVG
            && $this->current instanceof \DOMElement && !$this->current->hasChildNodes()
            && Elements::isA($this->current->tagName, Elements::IGNORE_FIRST_NEWLINE)
        ) {
            $data = substr($data, 1);
        }

        // fprintf(STDOUT, "Appending text %s.", $data);
        $node = $this->doc->createTextNode($data);
        $this->current->appendChild($node);
    }

    public function eof()
    {
        // If the $current isn't the $root, do we need to do anything?
    }

    public function parseError($msg, $line = 0, $col = 0)
    {
        $this->errors[] = sprintf('Line %d, Col %d: %s', $line, $col, $msg);
    }

    public function getErrors()
    {
        return $this->errors;
    }

    public function cdata($data)
    {
        $node = $this->doc->createCDATASection($data);
        $this->current->appendChild($node);
    }

    public function processingInstruction($name, $data = null)
    {
        // XXX: Ignore initial XML declaration, per the spec.
        if ($this->insertMode === static::IM_INITIAL && 'xml' === strtolower($name)) {
            return;
        }

        // Important: The processor may modify the current DOM tree however it sees fit.
        if ($this->processor instanceof InstructionProcessor) {
            $res = $this->processor->process($this->current, $name, $data);
            if (!empty($res)) {
                $this->current = $res;
            }
            $this->openTags = $this->openAutocloseP = array();
            $this->openTagsFrom = null;

            return;
        }

        // Otherwise, this is just a dumb PI element.
        $node = $this->doc->createProcessingInstruction($name, $data);

        $this->current->appendChild($node);
    }

    // ==========================================================================
    // UTILITIES
    // ==========================================================================

    /**
     * Apply normalization rules to a tag name.
     * See sections 2.9 and 8.1.2.
     *
     * @param string $tagName
     *
     * @return string The normalized tag name.
     */
    protected function normalizeTagName($tagName)
    {
        /*
         * Section 2.9 suggests that we should not do this. if (strpos($name, ':') !== false) { // We know from the grammar that there must be at least one other // char besides :, since : is not a legal tag start. $parts = explode(':', $name); return array_pop($parts); }
         */
        return $tagName;
    }

    protected function quirksTreeResolver($name)
    {
        throw new \Exception('Not implemented.');
    }

    /**
     * Whether the insertion point is directly inside the <head> of the document.
     */
    private function isInHead(): bool
    {
        return null !== $this->headElement && $this->current === $this->headElement;
    }

    /**
     * Whether the content at the insertion point belongs into a <body> which is not there yet.
     */
    private function isBodyMissing(): bool
    {
        return !$this->frag && !$this->bodyElement
            && $this->current === ($this->doc->documentElement ?: $this->doc);
    }

    /**
     * Open the <body> whose start tag was omitted, and the <head> before it.
     */
    private function implyBody(): void
    {
        if (!$this->headElement) {
            if ($this->insertMode > static::IM_BEFORE_HEAD) {
                $this->insertMode = static::IM_BEFORE_HEAD;
            }
            $this->startTag('head');
            $this->endTag('head');
        }
        $this->startTag('body');
    }

    private function setAttributes(\DOMElement $ele, $name, array $attributes): void
    {
        foreach ($attributes as $aName => $aVal) {
            // xmlns attributes can't be set
            if ('xmlns' === $aName) {
                continue;
            }

            if ($this->insertMode === static::IM_IN_SVG) {
                $aName = Elements::normalizeSvgAttribute($aName);
            } elseif ($this->insertMode === static::IM_IN_MATHML) {
                $aName = Elements::normalizeMathMlAttribute($aName);
            }

            $aVal = (string) $aVal;

            try {
                $prefix = ($pos = strpos($aName, ':')) ? substr($aName, 0, $pos) : false;

                if ('xmlns' === $prefix) {
                    $ele->setAttributeNS(self::NAMESPACE_XMLNS, $aName, $aVal);
                } elseif (false !== $prefix && isset($this->nsStack[0][$prefix])) {
                    $ele->setAttributeNS($this->nsStack[0][$prefix], $aName, $aVal);
                } else {
                    $ele->setAttribute($aName, $aVal);
                }
            } catch (\DOMException $e) {
                $this->parseError("Illegal attribute name for tag $name. Ignoring: $aName");
                continue;
            }

            // This is necessary on a non-DTD schema, like HTML5.
            if ('id' === $aName) {
                $ele->setIdAttribute('id', true);
            }
        }
    }

    /**
     * The namespace of the SVG or MathML content being parsed, or null in HTML content.
     */
    private function foreignContent(): ?string
    {
        return isset($this->nsStack[0][self::FOREIGN_CONTENT]) ? $this->nsStack[0][self::FOREIGN_CONTENT] : null;
    }

    /**
     * Close the open SVG and MathML elements, up to the closest HTML content.
     */
    private function closeForeignContent(): void
    {
        while ($this->current instanceof \DOMElement && null !== $this->foreignContent()) {
            $this->autoclose($this->current->tagName);
        }

        if (null === $this->foreignContent()) {
            $this->insertMode = static::IM_IN_BODY;
        }
    }

    /**
     * Automatically climb the tree and close the closest node with the matching $tag.
     *
     * @param string $tagName
     *
     * @return bool
     */
    protected function autoclose($tagName)
    {
        // Look for $tagName among the elements opened since the last call,
        // and count them on the way.
        $working = $this->current;
        $opened = array();
        $blocked = false;
        while ($working !== $this->openTagsFrom) {
            if (!$working instanceof \DOMElement) {
                // On the first call, or when the DOM changed, count all open elements again
                $this->openTags = $this->openAutocloseP = array();
                break;
            }
            $name = $working->tagName;
            if (!$blocked) {
                if ($name === $tagName) {
                    for ($closed = $this->current; $closed !== $working; $closed = $closed->parentNode) {
                        $this->popNamespaces($closed);
                    }
                    $this->popNamespaces($working);
                    $this->current = $working->parentNode;

                    return true;
                }
                // Same stop as below when looking for a <p>, but keep counting
                $blocked = 'p' === $tagName && $working !== $this->current && Elements::isA($name, Elements::AUTOCLOSE_P);
            }
            $opened[] = $name;
            $working = $working->parentNode;
        }
        for ($i = count($opened) - 1; $i >= 0; --$i) {
            $this->rememberOpenTag($opened[$i]);
        }
        $this->openTagsFrom = $this->current;

        // Use the counts to return early when no open element matches.
        // Walking up to the root every time is quadratic on deeply nested markup.
        if ($blocked || empty($this->openTags[$tagName])) {
            return false;
        }

        // Stop at an ancestor whose own insertion would already have closed
        // any open <p>. Inserting an AUTOCLOSE_P element calls autoclose('p'),
        // which moves the insertion point above the <p>, so no <p> can still
        // be open further up. Elements that are BLOCK_TAG but not AUTOCLOSE_P
        // (table, address, canvas, dd, hr, noscript, output, tfoot) are NOT
        // boundaries, because they nest inside a <p> without closing it.
        if ('p' === $tagName && 'p' !== $this->current->tagName) {
            // The closest AUTOCLOSE_P ancestor, the current node excepted
            $i = count($this->openAutocloseP) - (Elements::isA($this->current->tagName, Elements::AUTOCLOSE_P) ? 2 : 1);
            if (empty($this->openAutocloseP[$i])) {
                return false;
            }
        }

        for ($working = $this->current; $working instanceof \DOMElement; $working = $working->parentNode) {
            $name = $working->tagName;
            $this->forgetOpenTag($name);
            if ($name === $tagName) {
                // Every element from the current one up to $working is closed
                // here, so the namespaces they pushed go with them.
                for ($closed = $this->current; $closed !== $working; $closed = $closed->parentNode) {
                    $this->popNamespaces($closed);
                }
                $this->popNamespaces($working);
                $this->current = $working->parentNode;
                $this->openTagsFrom = $this->current;

                return true;
            }
        }

        // Only reached when the DOM changed behind our back
        $this->openTags = $this->openAutocloseP = array();
        $this->openTagsFrom = null;

        return false;
    }

    /**
     * The number of open elements.
     */
    private function depth(): int
    {
        $node = $this->current;
        if ($node !== $this->measured) {
            if ($this->measured && $node->parentNode === $this->measured) {
                ++$this->measuredDepth;
            } elseif ($this->measured && $this->measured->parentNode === $node) {
                --$this->measuredDepth;
            } else {
                $this->measuredDepth = 0;
                for ($up = $node; $up instanceof \DOMElement; $up = $up->parentNode) {
                    ++$this->measuredDepth;
                }
            }
            $this->measured = $node;
        }

        return $this->measuredDepth;
    }

    private function closeCurrent(): void
    {
        $node = $this->current;
        $this->popNamespaces($node);
        // Keep the counts of autoclose() right
        if ($this->openTagsFrom === $node) {
            $this->forgetOpenTag($node->tagName);
            $this->openTagsFrom = $node->parentNode;
        }
        $this->current = $node->parentNode;
    }

    private function rememberOpenTag(string $name): void
    {
        $this->openTags[$name] = isset($this->openTags[$name]) ? $this->openTags[$name] + 1 : 1;
        if (Elements::isA($name, Elements::AUTOCLOSE_P)) {
            $this->openAutocloseP[] = 'p' === $name;
        }
    }

    private function forgetOpenTag(string $name): void
    {
        --$this->openTags[$name];
        if (Elements::isA($name, Elements::AUTOCLOSE_P)) {
            array_pop($this->openAutocloseP);
        }
    }

    /**
     * Removes the namespaces an element pushed onto $nsStack when it was opened.
     *
     * @param \DOMNode $element The element being closed.
     */
    protected function popNamespaces($element)
    {
        $id = spl_object_id($element);
        if (isset($this->pushes[$id])) {
            for ($i = 0; $i < $this->pushes[$id][0]; ++$i) {
                array_shift($this->nsStack);
            }
            unset($this->pushes[$id]);
        }
    }

    /**
     * Checks if the given tagname is an ancestor of the present candidate.
     *
     * If $this->current or anything above $this->current matches the given tag
     * name, this returns true.
     *
     * @param string $tagName
     *
     * @return bool
     */
    protected function isAncestor($tagName)
    {
        $candidate = $this->current;
        while (XML_ELEMENT_NODE === $candidate->nodeType) {
            if ($candidate->tagName === $tagName) {
                return true;
            }
            $candidate = $candidate->parentNode;
        }

        return false;
    }

    /**
     * Returns true if the immediate parent element is of the given tagname.
     *
     * @param string $tagName
     *
     * @return bool
     */
    protected function isParent($tagName)
    {
        return $this->current->tagName === $tagName;
    }
}
