<?php

// Nav: the site header, picked by the global fl_global_nav.fl_nav_dropdown and rendered once per page
// (fl.renderGlobal('nav') in the site layout). Content comes from the fl_global_nav and fl_company
// globals.
//
// Variants (contract §6.1) are the three header hierarchies:
// - start: logoGroup wraps the logo and the links; the CTA follows;
// - center: the logo, the links and the CTA are siblings (no logoGroup);
// - end: the links group also holds the CTA (no logoGroup).
// Every variant embeds the same root (templates/_nav.twig: the <nav>, its scroll behaviours, the container that
// holds the hierarchy and the mobile bar of templates/_mobile.twig, then the mobile menu of templates/_menu.twig)
// and draws its logo and CTA with the shared templates/_logo.twig and _cta.twig.
//
// Container (docs/specs/LAYOUT.md, the inner rule): the <nav> spans the screen and paints the bar (its background,
// border, shadow, the scrolled background), so a bar wider than the content width still spans it; the container
// inside it holds the content at the Brand's gutter and content width, and lays it out. The mobile menu stays a
// child of the <nav>, so it opens as wide as the bar.
//
// Viewport: the editor hides 'links' on mobile and 'mobileMenu'/'mobileBar' on desktop. Each node of
// those subtrees carries the viewport itself, so the filter holds whether the editor prunes subtrees or
// single nodes. The CTA has none: with 'ctaMobile' its classes also style the CTA in the mobile bar.
//
// Scrolling: a sticky nav is the root's Position (sticky, its top and stack order); the runtime marks every nav as the
// page scrolls, so its Scrolled look (a background, a blur, a shadow) and its Hidden on scroll look (a move up) are
// the root's values in those states, and a nav that sets none stays as it is.
//
// Samples: 'logo' stands in for fl_company.fl_logo in the CP preview. Without a logo, the home link shows the company's
// name (fl_company.name), else the site's name.
//
// Logo (P7): the logo image is a node of its own, so a preset sizes it (a logo height, width auto) and a
// logo of any size, or the preview placeholder, takes the size of a logo. It takes only its own classes,
// never the link's (N18).
//
// Node ids are camelCase (logoGroup).

// P15 (docs/specs/P15-EVERY-VALUE.md): every element the templates draw is a node, and every value it renders is the
// preset's. The runtime only marks state (resources/runtime/HOOKS.md §1): a disclosure's aria-expanded, which its
// toggle takes (expanded) and the chevron or bars inside it follow (inExpanded); a panel's data-fl-open, without which
// it takes its Closed look; the nav's data-fl-scrolled and data-fl-scroll-hidden as the page scrolls. editor.states
// names the nodes that take each.

$link = [
    'id' => 'link', 'label' => 'Link', 'tag' => 'a', 'profile' => 'link',
    'styleRef' => ['button-style', 'link-style'], 'viewport' => 'desktop',
    'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
];

$linkItem = ['id' => 'linkItem', 'label' => 'Link item', 'tag' => 'li', 'profile' => 'tag:div', 'viewport' => 'desktop', 'children' => [$link]];

// A dropdown's chevron: drawn in currentColor, so it takes its toggle's text colour; it turns while its toggle is open.
$chevron = static fn (string $id, string $viewport): array => [
    'id' => $id, 'label' => 'Chevron', 'tag' => 'svg', 'viewport' => $viewport,
    'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'rotate', 'scale', 'translateX', 'translateY', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'],
    'initial' => ['style' => ['imageWidth' => '10px', 'imageHeight' => '6px', 'transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-in-out', 'rotate' => ['inExpanded' => '180']]],
];

// A dropdown item: the trigger, a <button> holding the label and the chevron, or, when the dropdown header is a link,
// that <a> beside a chevron-only toggle, in a header row; then the panel it opens, over the page.
$dropdownItem = [
    'id' => 'dropdownItem', 'label' => 'Dropdown', 'tag' => 'li', 'profile' => 'tag:div', 'viewport' => 'desktop',
    'initial' => ['style' => ['position' => 'relative']],
    'children' => [
        [
            'id' => 'dropdownHeader', 'label' => 'Dropdown header', 'tag' => 'div', 'viewport' => 'desktop',
            'initial' => ['style' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '1.5']],
            'children' => [
                [
                    'id' => 'dropdownHeaderLink', 'label' => 'Dropdown header link', 'tag' => 'a', 'profile' => 'link',
                    'styleRef' => ['button-style', 'link-style'], 'viewport' => 'desktop',
                    'initial' => ['focusRing' => 'outside'],
                ],
                [
                    'id' => 'dropdownToggle', 'label' => 'Dropdown toggle', 'tag' => 'button', 'profile' => 'tag:div', 'viewport' => 'desktop',
                    'initial' => ['style' => ['paddingAll' => '1', 'cursor' => 'pointer'], 'focusRing' => 'outside'],
                ],
            ],
        ],
        [
            'id' => 'dropdown', 'label' => 'Dropdown trigger', 'tag' => 'button', 'profile' => 'link',
            'styleRef' => ['button-style', 'link-style'], 'viewport' => 'desktop', 'controls' => ['+gap'],
            'initial' => ['style' => ['textStyle' => 'body-md', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'gap' => '1', 'paddingY' => '2', 'cursor' => 'pointer'], 'focusRing' => 'outside'],
            'children' => [$chevron('dropdownChevron', 'desktop')],
        ],
        [
            // Curated: the div controls (with the shadow-lg of every shipped panel) plus their z-50.
            'id' => 'dropdownPanel', 'label' => 'Dropdown panel', 'tag' => 'div', 'viewport' => 'desktop',
            'controls' => ['+zIndex'],
            'initial' => ['style' => [
                'position' => 'absolute', 'top' => 'full', 'left' => '0', 'transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-out',
                'opacity' => ['closed' => '0'], 'cssVisibility' => ['closed' => 'invisible'],
            ]],
            'children' => [
                [
                    'id' => 'dropdownLink', 'label' => 'Dropdown link', 'tag' => 'a', 'profile' => 'link',
                    'styleRef' => ['button-style', 'link-style'], 'viewport' => 'desktop',
                    'initial' => ['focusRing' => 'outside'],
                ],
            ],
        ],
    ],
];

$cta = ['use' => 'button', 'id' => 'cta', 'label' => 'CTA'];

// The desktop CTA's wrapper: it shows the CTA from md, where the mobile bar's goes.
$ctaWrap = [
    'id' => 'ctaWrap', 'label' => 'CTA wrapper', 'tag' => 'div', 'viewport' => 'desktop',
    'initial' => ['style' => ['containerDisplay' => ['base' => 'none', 'md' => 'flex']]],
    'children' => [$cta],
];

// The logo: a link to the home page holding the logo image, which takes its own classes, never the link's (N18).
$logo = [
    'id' => 'logoLink', 'label' => 'Logo link', 'tag' => 'a', 'profile' => 'tag:a',
    'initial' => ['focusRing' => 'outside'],
    'children' => [[
        'id' => 'logo', 'label' => 'Logo', 'tag' => 'img', 'sample' => 'logo',
        'controls' => ['imageHeight', 'imageWidth', 'maxWidth', 'objectFit', 'opacity', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'],
    ]],
];

$mobileMenu = [
    // Curated: the div controls plus z-50 (P1 curated gap, contract §1.1); the shipped border-t is the
    // tag:div profile's top border width. It drops under the bar, as wide as the nav, and shows while open.
    'id' => 'mobileMenu', 'label' => 'Mobile menu', 'tag' => 'div', 'viewport' => 'mobile',
    'controls' => ['+zIndex'],
    'initial' => ['style' => ['position' => 'absolute', 'top' => 'full', 'left' => '0', 'containerDisplay' => ['base' => 'flex', 'closed' => 'none']]],
    'children' => [
        [
            'id' => 'mobileLink', 'label' => 'Mobile link', 'tag' => 'a', 'profile' => 'link',
            'styleRef' => ['button-style', 'link-style'], 'viewport' => 'mobile',
            'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
        ],
        [
            // The <button> that opens its sub-list, with the div controls plus cursor (curated): a row of the
            // menu, not a styled button.
            'id' => 'mobileDropdown', 'label' => 'Mobile dropdown', 'tag' => 'button', 'profile' => 'tag:div', 'viewport' => 'mobile',
            'controls' => ['+cursor'],
            'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
            'children' => [$chevron('mobileDropdownChevron', 'mobile')],
        ],
        [
            'id' => 'mobileDropdownList', 'label' => 'Mobile dropdown list', 'tag' => 'div', 'viewport' => 'mobile',
            'initial' => ['style' => ['containerDisplay' => ['base' => 'flex', 'closed' => 'none'], 'flexDirection' => 'column', 'paddingLeft' => '4']],
            'children' => [
                [
                    'id' => 'mobileDropdownLink', 'label' => 'Mobile dropdown link', 'tag' => 'a', 'profile' => 'link',
                    'styleRef' => ['button-style', 'link-style'], 'viewport' => 'mobile',
                    'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
                ],
            ],
        ],
        ['use' => 'button', 'id' => 'mobileCta', 'label' => 'Mobile CTA', 'viewport' => 'mobile', 'initial' => ['style' => ['containerDisplay' => 'inline']]],
    ],
];

// The hamburger: a button of three bars that turn into a cross while the menu is open (each bar's Open look).
$bar = static fn (string $id, string $label, array $open): array => [
    'id' => $id, 'label' => $label, 'tag' => 'span', 'viewport' => 'mobile',
    'controls' => ['containerDisplay', 'bgColor', 'borderRadius', 'imageWidth', 'imageHeight', 'opacity', 'rotate', 'translateX', 'translateY', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'],
    'initial' => ['style' => ['containerDisplay' => 'block', 'transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-in-out', ...$open]],
];
$mobileToggle = [
    'id' => 'mobileToggle', 'label' => 'Menu button', 'tag' => 'button', 'profile' => 'tag:div', 'viewport' => 'mobile',
    'initial' => ['style' => [
        'containerDisplay' => ['base' => 'inline', 'md' => 'none'], 'size' => '10', 'flexShrink' => 'shrink-0', 'flexDirection' => 'column',
        'alignItems' => 'center', 'justifyContent' => 'center', 'gap' => '1.5', 'cursor' => 'pointer',
    ], 'focusRing' => 'outside'],
    'children' => [
        $bar('barTop', 'Top bar', ['translateY' => ['inExpanded' => '2'], 'rotate' => ['inExpanded' => '45']]),
        $bar('barMiddle', 'Middle bar', ['opacity' => ['inExpanded' => '0']]),
        $bar('barBottom', 'Bottom bar', ['translateY' => ['inExpanded' => '-2'], 'rotate' => ['inExpanded' => '-45']]),
    ],
];

// The mobile bar: the CTA again (when 'ctaMobile' is on) and the hamburger, laid out as one row on phones and left to
// the container's row from md (contents).
$mobileBar = [
    'id' => 'mobileBar', 'label' => 'Mobile bar', 'tag' => 'div', 'viewport' => 'mobile',
    'initial' => ['style' => ['containerDisplay' => ['base' => 'flex', 'md' => 'contents'], 'alignItems' => 'center', 'gap' => '3']],
    'children' => [
        ['id' => 'mobileCtaWrap', 'label' => 'Mobile bar CTA', 'tag' => 'div', 'viewport' => 'mobile', 'initial' => ['style' => ['containerDisplay' => ['md' => 'none']]]],
        $mobileToggle,
    ],
];

// The desktop list: a <ul> with the box controls of a div, hidden below md, where the mobile menu lists the links; its
// display from md, its alignment and its gap are the preset's.
$linkList = [
    'id' => 'linkList', 'label' => 'Link list', 'tag' => 'ul', 'profile' => 'tag:div', 'viewport' => 'desktop',
    'initial' => ['style' => ['containerDisplay' => ['base' => 'none', 'md' => 'flex'], 'alignItems' => 'center', 'gap' => '10']],
    'children' => [$linkItem, $dropdownItem],
];

$links = ['id' => 'links', 'label' => 'Links group', 'tag' => 'div', 'viewport' => 'desktop', 'children' => [$linkList]];

$container = static fn (array $children): array => ['id' => 'container', 'label' => 'Container', 'tag' => 'div', 'children' => $children];

// The <nav>: it spans the screen and paints the bar; sticky, it stays at the top while the page scrolls under it, and
// takes its Scrolled look past the scroll threshold and its Hidden on scroll look while the page scrolls down.
$nav = static fn (array $children): array => [
    'id' => 'nav', 'label' => 'Nav', 'tag' => 'nav',
    'initial' => ['style' => ['position' => 'relative']],
    'children' => $children,
];

return [
    'handle' => 'nav',
    'name' => 'Nav',
    'description' => 'The header of every page: the logo, the menu with its dropdowns, and a button.',
    'category' => 'globals',
    'icon' => 'nav',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'bars',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => null,
        'engine' => null,
        'presetField' => null,
        'global' => 'fl_global_nav.fl_nav_dropdown',
    ],
    'props' => [
        'logo' => [
            'type' => 'asset',
            'label' => 'Logo',
            'source' => '@global:fl_company.fl_logo',
            'placeholder' => ['sample' => 'logo', 'alt' => 'YourBrand'],
            'sample' => 'logo',
        ],
        // The home link's text where there is no logo: the company's name, as the footer's copyright holder, else the
        // site's name, which Craft always has, so the link is never empty (WCAG 2.4.4).
        'companyName' => [
            'type' => 'text',
            'label' => 'Company name',
            'source' => '@global:fl_company.name',
            'placeholder' => 'YourBrand',
            'node' => 'logoLink',
        ],
        'siteName' => [
            'type' => 'text',
            'label' => 'Site name',
            'source' => '@global:fl_company.site.name',
            'placeholder' => 'YourBrand',
            'node' => 'logoLink',
        ],
        // The fl_nav items (P3-CONTRACTS §3.3): a Normal Link (fl_entry_normalLink: fl_link) or a Dropdown
        // Link (fl_dropdown_link: the fl_dropdown_header ContentBlock and the fl_link_collection items),
        // told apart by the entry type. The placeholder objects are keyed by sub-prop.
        'items' => [
            'type' => 'blocks',
            'label' => 'Navigation',
            'source' => '@global:fl_global_nav.fl_nav',
            'placeholder' => [
                ['type' => 'fl_entry_normalLink', 'link' => ['label' => 'Home', 'url' => '#']],
                ['type' => 'fl_entry_normalLink', 'link' => ['label' => 'About', 'url' => '#']],
                ['type' => 'fl_dropdown_link', 'link' => null, 'label' => 'Services', 'hasLink' => false, 'headerLink' => ['label' => 'Services', 'url' => '#'], 'children' => [
                    ['label' => 'Web Design', 'url' => '#'],
                    ['label' => 'Development', 'url' => '#'],
                    ['label' => 'Branding', 'url' => '#'],
                ]],
                ['type' => 'fl_entry_normalLink', 'link' => ['label' => 'Contact', 'url' => '#']],
            ],
            'node' => ['linkList', 'mobileMenu'],
        ],
        'items.type' => [
            'type' => 'text',
            'label' => 'Item type',
            'source' => 'type.handle',
            'placeholder' => 'fl_entry_normalLink',
        ],
        'items.link' => [
            'type' => 'link',
            'label' => 'Link',
            'source' => 'fl_link',
            'placeholder' => ['label' => 'Home', 'url' => '#'],
        ],
        'items.label' => [
            'type' => 'text',
            'label' => 'Dropdown label',
            'source' => 'fl_dropdown_header.fl_simpleLabel',
            'placeholder' => 'Services',
        ],
        'items.hasLink' => [
            'type' => 'custom',
            'label' => 'Dropdown header is a link',
            'source' => 'fl_dropdown_header.fl_light_switch',
            'placeholder' => false,
        ],
        'items.headerLink' => [
            'type' => 'link',
            'label' => 'Dropdown header link',
            'source' => 'fl_dropdown_header.fl_link',
            'placeholder' => ['label' => 'Services', 'url' => '#'],
        ],
        'items.children' => [
            'type' => 'links',
            'label' => 'Dropdown links',
            'source' => 'fl_link_collection',
            'placeholder' => [['label' => 'Web Design', 'url' => '#']],
        ],
        'cta' => [
            'type' => 'link',
            'label' => 'CTA',
            'source' => '@global:fl_global_nav.cta_link',
            'placeholder' => ['label' => 'Get started', 'url' => '#'],
        ],
    ],
    'toggles' => [
        'ctaMobile' => ['label' => 'Show in the mobile bar', 'default' => false, 'section' => 'visibility', 'node' => 'cta'],
    ],
    'options' => [
        'openMode' => [
            'label' => 'Open trigger',
            'values' => [
                ['value' => 'hover', 'label' => 'Hover'],
                ['value' => 'click', 'label' => 'Click'],
            ],
            'default' => 'hover',
            'section' => 'interactions',
            'node' => ['dropdown', 'dropdownPanel'],
        ],
        // How the phone menu shows a dropdown: Expand opens its links as a sub-list; Flatten makes it its own link
        // («Make the label a link»), or its links when it has none, so a dropdown never leaves the menu.
        'mobileDropdowns' => [
            'label' => 'Dropdowns on phones',
            'values' => [
                ['value' => 'expand', 'label' => 'Expand'],
                ['value' => 'flatten', 'label' => 'Flatten'],
            ],
            'default' => 'expand',
            'section' => 'interactions',
            'node' => ['mobileMenu', 'mobileDropdown'],
        ],
        // How far the page scrolls before the nav takes its Scrolled look and, scrolling down, its Hidden on scroll
        // look (P15): the runtime reads them from the nav's hooks (resources/runtime/HOOKS.md §1.1).
        'scrolledAfter' => [
            'label' => 'Scrolled after',
            'values' => [
                ['value' => '0', 'label' => '0 px'],
                ['value' => '20', 'label' => '20 px'],
                ['value' => '50', 'label' => '50 px'],
                ['value' => '100', 'label' => '100 px'],
                ['value' => '200', 'label' => '200 px'],
            ],
            'default' => '20',
            'section' => 'interactions',
            'node' => 'nav',
        ],
        'hideAfter' => [
            'label' => 'Hide on scroll after',
            'values' => [
                ['value' => '80', 'label' => '80 px'],
                ['value' => '160', 'label' => '160 px'],
                ['value' => '320', 'label' => '320 px'],
                ['value' => '640', 'label' => '640 px'],
            ],
            'default' => '80',
            'section' => 'interactions',
            'node' => 'nav',
        ],
    ],
    'samples' => [
        'logo' => ['label' => 'Logo'],
    ],
    'variants' => [
        'start' => [
            'label' => 'Logo and links start',
            'nodes' => [$nav([
                $container([
                    ['id' => 'logoGroup', 'label' => 'Logo group', 'tag' => 'div', 'children' => [$logo, $links]],
                    $ctaWrap,
                    $mobileBar,
                ]),
                $mobileMenu,
            ])],
        ],
        'center' => [
            'label' => 'Links center',
            'nodes' => [$nav([$container([$logo, $links, $ctaWrap, $mobileBar]), $mobileMenu])],
        ],
        'end' => [
            'label' => 'Links and CTA end',
            'nodes' => [$nav([
                $container([
                    $logo,
                    ['id' => 'links', 'label' => 'Links group', 'tag' => 'div', 'viewport' => 'desktop', 'children' => [$linkList, $ctaWrap]],
                    $mobileBar,
                ]),
                $mobileMenu,
            ])],
        ],
    ],
    'editor' => [
        // The editor opens a state while the selected node is one of its reveals or inside one (P7): a
        // dropdown panel or link, anything in the mobile menu, a link of a mobile dropdown.
        'previewStates' => [
            ['key' => 'dropdownOpen', 'label' => 'Dropdowns open', 'reveals' => ['dropdownPanel']],
            ['key' => 'mobileMenuOpen', 'label' => 'Mobile menu open', 'reveals' => ['mobileMenu']],
            ['key' => 'mobileDropdownOpen', 'label' => 'Mobile dropdowns open', 'reveals' => ['mobileDropdownList']],
        ],
        'repeat' => null,
        'states' => [
            'expanded' => ['dropdown', 'dropdownToggle', 'mobileToggle', 'mobileDropdown'],
            'inExpanded' => ['dropdownChevron', 'mobileDropdownChevron', 'barTop', 'barMiddle', 'barBottom'],
            'closed' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
            'starting' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
            'scrolled' => ['nav'],
            'scrollHidden' => ['nav'],
        ],
    ],
];
