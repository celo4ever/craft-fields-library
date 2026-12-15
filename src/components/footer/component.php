<?php

// Footer: the site footer, picked by the global fl_footer.fl_footer_dropdown and rendered once per page
// (fl.renderGlobal('footer') in the site layout). Content comes from the fl_company and fl_footer globals. Two variants
// group its presets: 'default' («Without form») and 'form' («With form»: the newsletter, or any form of the site's
// forms plugin). Both share the logo column, the link columns and the bottom bar (templates/_social.twig, _bottom.twig).
//
// Every text renders its content and nothing without it; the preview shows the placeholders. The copyright
// line is the translatable '© {year} {holder}. All rights reserved.', its holder the company's name
// (fl_company.name).
//
// Form ('form'): a form of the site's forms plugin picked in the Footer global's «Form» field (fl_form,
// fields\FormField, docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §1), in the form box at the end of the grid, under
// the Footer global's «Form title» and «Form text». A preset places the box: a column beside the links, or a band
// across the top (its order and width). The forms plugin gives the form its fields and its backend; without one picked
// the box shows its texts only. Its node is the form fragment, whose parts the presets style. The box's node ids are
// not the 2.6.0 newsletter's, whose settings TemplateValuesUpgrade::DROPPED drops from every footer.
//
// Image and contact ('default', hidden in a new preset): the Footer global's «Image» fills a panel before the
// container, absolute inside it, so it takes the footer's height and gives it none; the company's contact shows in
// the logo column: its phone (fl_company.tel) under the translatable «Call us», a tel: link, its email (mail), a
// mailto: link, and its address (address, a Craft Addresses field), in the lines Craft's formatter gives it.
//
// Samples: 'logo' and 'socialIcon' stand in for fl_company.fl_logo and the icon a social link of no listed network
// uploads, in the CP preview; 'form' names the form the preview shows. The preview's social links are networks.
//
// Social icons: a link of a listed network (fl_social_network, social\Networks) draws the network's icon in
// currentColor, its name for assistive technology beside it; any other shows its uploaded icon.
//
// Logo (P7): the logo image is a node of its own, sized by the preset (a logo height, width auto), like
// the nav's.
//
// The social icon renders twice (logo column and bottom bar) with the same classes, so it is one node;
// its 'social' and 'socialBottom' toggles say where it shows (P8: they belong to the node). The node is the
// link, a box its icon image fills. Each copy sits in its own row, 'socialRow' in the logo column and
// 'socialRowBottom' in the bottom bar, whose layout, gap and margin are the preset's; the bottom row holds
// the same socialIcon node, which the tree lists once, under socialRow.
//
// Container (docs/specs/LAYOUT.md, the inner rule): the <footer> spans the screen and paints its background; the container
// inside it holds the grid, the divider and the bottom bar at the Brand's gutter and content width.
//
// Node ids are camelCase (logoCol); the two link lists use the 'links' fragment (columnList.link,
// privacyNav.link).
$logo = [
    'id' => 'logo', 'label' => 'Logo', 'tag' => 'img', 'sample' => 'logo',
    'controls' => ['containerDisplay', 'imageHeight', 'imageWidth', 'maxWidth', 'objectFit', 'opacity', 'marginBottom'],
    'initial' => ['style' => ['containerDisplay' => 'block']],
];
// Its colour is the Brand's neutral-600 (docs/specs/TEMPLATE-VALUES.md).
$description = [
    'id' => 'description', 'label' => 'Description', 'tag' => 'p',
    'initial' => ['style' => ['textStyle' => 'body-md', 'textSize' => 'text-sm', 'lineHeight' => '1.7143', 'textColor' => 'neutral-600', 'maxWidth' => '384px']],
];
$socialRow = [
    'id' => 'socialRow', 'label' => 'Social icons', 'tag' => 'div',
    'initial' => ['style' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3', 'marginTop' => '4']],
    'children' => [
        [
            'id' => 'socialIcon', 'label' => 'Social icon', 'tag' => 'a', 'sample' => 'socialIcon',
            'initial' => ['style' => ['containerDisplay' => 'inline', 'overflow' => 'hidden'], 'focusRing' => 'outside'],
            'controls' => [
                // The text colour is a network icon's (currentColor).
                'containerDisplay', 'textColor', 'bgColor', 'borderRadius', 'borderWidth', 'borderColor', 'hoverEffect', 'imageWidth', 'imageHeight',
                // P7: the border style, the hover effects and transforms, and their transition.
                'borderStyle', 'boxShadow', 'opacity', 'scale', 'rotate', 'translateY',
                'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
            ],
            'children' => [
                // The network's name, for screen readers only; an icon of the site's own, an image filling the link.
                ['id' => 'socialLabel', 'label' => 'Network name', 'tag' => 'span', 'initial' => ['style' => ['textStyle' => 'body-md', 'cssVisibility' => 'screen-reader']]],
                [
                    'id' => 'socialImage', 'label' => 'Own icon', 'tag' => 'img',
                    'controls' => ['containerDisplay', 'imageWidth', 'imageHeight', 'objectFit', 'opacity'],
                    'initial' => ['style' => ['containerDisplay' => 'block', 'size' => 'full']],
                ],
            ],
        ],
    ],
];
$columnsCol = [
    'id' => 'columnsCol', 'label' => 'Links column', 'tag' => 'div',
    'children' => [
        [
            'id' => 'columnItem', 'label' => 'Column', 'tag' => 'div',
            'children' => [
                ['id' => 'columnHeader', 'label' => 'Header', 'tag' => 'p', 'initial' => ['style' => ['containerDisplay' => 'block']]],
                ['use' => 'links', 'id' => 'columnList', 'label' => 'List', 'itemLabel' => 'Link'],
            ],
        ],
    ],
];
$bottom = [
    ['id' => 'footerHr', 'label' => 'Divider', 'tag' => 'hr'],
    [
        'id' => 'footerBottom', 'label' => 'Bottom', 'tag' => 'div',
        'children' => [
            ['id' => 'copyright', 'label' => 'Copyright', 'tag' => 'p'],
            ['use' => 'links', 'id' => 'privacyNav', 'label' => 'Privacy nav', 'itemLabel' => 'Privacy link'],
            [
                'id' => 'socialRowBottom', 'label' => 'Bottom social icons', 'tag' => 'div',
                'initial' => ['style' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3']],
            ],
        ],
    ],
];

return [
    'handle' => 'footer',
    'name' => 'Footer',
    'description' => 'The footer of every page: the logo, a short text, columns of links, social icons, and a newsletter form or an image.',
    'category' => 'globals',
    'icon' => 'footer',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'border-bottom',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => null,
        'engine' => null,
        'presetField' => null,
        'global' => 'fl_footer.fl_footer_dropdown',
    ],
    'props' => [
        'logo' => [
            'type' => 'asset',
            'label' => 'Logo',
            'source' => '@global:fl_company.fl_logo',
            'placeholder' => ['sample' => 'logo', 'alt' => 'YourBrand'],
            'sample' => 'logo',
            'node' => 'logo',
        ],
        'description' => [
            'type' => 'text',
            'label' => 'Description',
            'source' => '@global:fl_footer.description',
            'placeholder' => 'Short description about what your company does and what you stand for.',
        ],
        'social' => [
            'type' => 'blocks',
            'label' => 'Social media',
            'source' => '@global:fl_company.fl_social_media_collection',
            'placeholder' => [
                ['url' => '#', 'network' => 'facebook'],
                ['url' => '#', 'network' => 'instagram'],
                ['url' => '#', 'network' => 'linkedin'],
            ],
            'sample' => 'socialIcon',
            'node' => ['socialRow', 'socialRowBottom'],
        ],
        // fl_social_media items: the network (social\Networks, whose icon the footer draws), a URL-only Link field and
        // the icon image of a network the list does not have («Other»).
        'social.network' => [
            'type' => 'text',
            'label' => 'Social network',
            'source' => 'fl_social_network',
        ],
        'social.url' => [
            'type' => 'link',
            'label' => 'Social link',
            'source' => 'fl_simple_url',
            'placeholder' => '#',
        ],
        'social.icon' => [
            'type' => 'asset',
            'label' => 'Social icon',
            'source' => 'fl_image',
            'sample' => 'socialIcon',
        ],
        'columns' => [
            'type' => 'blocks',
            'label' => 'Link columns',
            'source' => '@global:fl_footer.fl_footer_columns',
            'placeholder' => [
                ['header' => 'Product', 'links' => ['Features', 'Pricing', 'Changelog', 'Docs']],
                ['header' => 'Company', 'links' => ['About', 'Blog', 'Careers', 'Press']],
                ['header' => 'Legal', 'links' => ['Privacy', 'Terms', 'Cookies']],
            ],
            'node' => 'columnItem',
        ],
        // fl_footer_column items: the header ContentBlock (label, or a link when its switch is on) and the
        // link collection.
        'columns.header' => [
            'type' => 'text',
            'label' => 'Column header',
            'source' => 'fl_footer_column_header.fl_simpleLabel',
            'placeholder' => 'Product',
        ],
        'columns.headerHasLink' => [
            'type' => 'custom',
            'label' => 'Header is a link',
            'source' => 'fl_footer_column_header.fl_light_switch',
            'placeholder' => false,
        ],
        'columns.headerLink' => [
            'type' => 'link',
            'label' => 'Header link',
            'source' => 'fl_footer_column_header.fl_link',
            'placeholder' => ['label' => 'Product', 'url' => '#'],
        ],
        'columns.links' => [
            'type' => 'links',
            'label' => 'Column links',
            'source' => 'fl_link_collection',
            'placeholder' => ['Features', 'Pricing', 'Changelog', 'Docs'],
        ],
        'privacyLinks' => [
            'type' => 'links',
            'label' => 'Privacy links',
            'source' => '@global:fl_footer.fl_privacy_links',
            'placeholder' => [
                ['label' => 'Privacy Policy', 'url' => '#'],
                ['label' => 'Terms of Service', 'url' => '#'],
            ],
            'node' => 'privacyNav',
        ],
        'copyright' => [
            'type' => 'text',
            'label' => 'Copyright holder',
            'source' => '@global:fl_company.name',
            'placeholder' => 'YourBrand',
        ],
        // A form of the site's forms plugin, a newsletter, picked in the Footer global's «Form» field.
        'form' => [
            'type' => 'form',
            'label' => 'Form',
            'source' => '@global:fl_footer.fl_form',
            'placeholder' => 'newsletter',
            'sample' => 'form',
            'node' => 'formBox',
        ],
        'formTitle' => [
            'type' => 'text',
            'label' => 'Form title',
            'source' => '@global:fl_footer.formTitle',
            'placeholder' => 'Get the latest news',
        ],
        'formText' => [
            'type' => 'text',
            'label' => 'Form text',
            'source' => '@global:fl_footer.formText',
            'placeholder' => 'Product updates and new articles, once a month. No spam.',
        ],
        'image' => [
            'type' => 'asset',
            'label' => 'Image',
            'source' => '@global:fl_footer.image',
            'placeholder' => ['picture' => 5],
            'sample' => 'image',
            'node' => 'imagePanel',
        ],
        'phone' => [
            'type' => 'text',
            'label' => 'Phone',
            'source' => '@global:fl_company.tel',
            'placeholder' => '0123 456 789',
        ],
        'email' => [
            'type' => 'text',
            'label' => 'Email',
            'source' => '@global:fl_company.mail',
            'placeholder' => 'hello@example.com',
        ],
        'address' => [
            'type' => 'address',
            'label' => 'Address',
            'source' => '@global:fl_company.address',
            'placeholder' => ['Calle Mayor 1', '28013 Madrid'],
            'node' => 'address',
        ],
    ],
    'toggles' => [
        'social' => ['label' => 'Show in the logo column', 'default' => true, 'section' => 'visibility', 'node' => 'socialIcon'],
        'socialBottom' => ['label' => 'Show in the bottom bar', 'default' => true, 'section' => 'visibility', 'node' => 'socialIcon'],
    ],
    'samples' => [
        'logo' => ['label' => 'Logo'],
        'socialIcon' => ['label' => 'Social icon'],
        'form' => ['label' => 'Form', 'kind' => 'form'],
        'image' => ['label' => 'Image'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Without form',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'footer', 'label' => 'Footer', 'tag' => 'footer',
                    'children' => [
                        [
                            'id' => 'imagePanel', 'label' => 'Image panel', 'tag' => 'div', 'hidden' => true, 'initial' => ['style' => ['position' => 'relative']],
                            'children' => [
                                ['use' => 'image', 'id' => 'image', 'sample' => 'image', 'initial' => ['style' => ['position' => 'absolute', 'insetAll' => '0', 'size' => 'full', 'objectFit' => 'cover']]],
                            ],
                        ],
                        [
                            'id' => 'container', 'label' => 'Container', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'logoCol', 'label' => 'Logo column', 'tag' => 'div',
                                            'children' => [
                                                $logo,
                                                [
                                                    'id' => 'contact', 'label' => 'Contact', 'tag' => 'div', 'hidden' => true,
                                                    'children' => [
                                                        ['id' => 'contactLabel', 'label' => 'Contact label', 'tag' => 'p'],
                                                        ['id' => 'phone', 'label' => 'Phone', 'tag' => 'p', 'children' => [['id' => 'phoneLink', 'label' => 'Phone link', 'tag' => 'a', 'profile' => 'tag:a', 'initial' => ['focusRing' => 'outside']]]],
                                                        ['id' => 'email', 'label' => 'Email', 'tag' => 'p', 'children' => [['id' => 'emailLink', 'label' => 'Email link', 'tag' => 'a', 'profile' => 'tag:a', 'initial' => ['focusRing' => 'outside']]]],
                                                        ['id' => 'address', 'label' => 'Address', 'tag' => 'address', 'profile' => 'tag:p', 'initial' => ['style' => ['fontStyle' => 'normal']]],
                                                    ],
                                                ],
                                                $description,
                                                $socialRow,
                                            ],
                                        ],
                                        $columnsCol,
                                    ],
                                ],
                                ...$bottom,
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'form' => [
            'label' => 'With form',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'footer', 'label' => 'Footer', 'tag' => 'footer',
                    'children' => [
                        [
                            'id' => 'container', 'label' => 'Container', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'logoCol', 'label' => 'Logo column', 'tag' => 'div',
                                            'children' => [$logo, $description, $socialRow],
                                        ],
                                        $columnsCol,
                                        [
                                            'id' => 'formBox', 'label' => 'Form box', 'tag' => 'div',
                                            'children' => [
                                                [
                                                    'id' => 'formIntro', 'label' => 'Form intro', 'tag' => 'div',
                                                    'children' => [
                                                        ['id' => 'formTitle', 'label' => 'Form title', 'tag' => 'p'],
                                                        ['id' => 'formText', 'label' => 'Form text', 'tag' => 'p'],
                                                    ],
                                                ],
                                                // Its parts are the form fragment's.
                                                ['use' => 'form', 'id' => 'form', 'label' => 'Form', 'sample' => 'form'],
                                            ],
                                        ],
                                    ],
                                ],
                                ...$bottom,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => null,
        // The divider renders only while its node has classes.
        'serverNodes' => ['footerHr'],
    ],
];
