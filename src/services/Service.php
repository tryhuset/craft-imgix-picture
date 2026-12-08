<?php

/**
 * Craft Imgix Picture plugin for Craft CMS 3.x
 *
 * Create responsive image tags and json objects from config file, using the imgIX service.
 *
 * @link      https://apt.no
 * @copyright Copyright (c) 2021 thomas@apt.no
 */

namespace apt\craftimgixpicture\services;

use apt\craftimgixpicture\CraftImgixPicture;

use Craft;
use craft\base\Component;
use craft\elements\Asset;
use craft\web\View;
use craft\helpers\Template;

// use superbig\imgix\Imgix;

/**
 * @author    thomas@apt.no
 * @package   CraftImgixPicture
 * @since     1.0.0
 */
class Service extends Component
{
    public static $SAFE_FILEFORMATS = ['jpg', 'jpeg', 'gif', 'png'];

    protected $styles;
    protected $defaultImgixOptions = [];
    protected $defaultExclude = [];
    protected $imgix;

    public function __construct($data = [])
    {

        parent::__construct($data);
        $this->styles = CraftImgixPicture::getInstance()->settings->imageStyles;
        $this->defaultImgixOptions = CraftImgixPicture::getInstance()->settings->options;
        $this->defaultExclude = CraftImgixPicture::getInstance()->settings->exclude;
        $this->imgix = CraftImgixPicture::getInstance()->imgix;
    }

    // Public Methods
    // =========================================================================

    public function getStyle($key)
    {
        if (!isset($this->styles[$key])) {
            throw new \Exception(Craft::t('craft-imgix-picture', "CraftImgixPicture: Style named \"{key}\" does not exist.\n Please add it to your config/craft-imgix-picture.", ['key' => $key]));
        }

        return $this->styles[$key];
    }

    /**
     * Whether Imgix can serve the asset: it must live in a volume that has an Imgix domain
     * configured. Assets without a volume (temporary uploads, e.g. in drafts) can't be.
     */
    public function canServeAsset(Asset $asset): bool
    {
        if (!$asset->volumeId) {
            return false;
        }

        $volume = $asset->getVolume();

        return array_key_exists($volume->handle, CraftImgixPicture::getInstance()->getSettings()->domains);
    }

    /*
     * @return mixed
     */
    public function getArray(Asset $asset = null, $key = 'default', array $options = [])
    {
        if (!$asset || !$this->canServeAsset($asset)) {
            return null;
        }

        $result = [];
        $style = $this->getStyle($key);
        $imgixOptions = $this->defaultImgixOptions;
        $exclude = array_merge($this->defaultExclude, $style['exclude'] ?? []);

        if ($asset->kind === 'video') {
            return $this->getVideoArray($asset, $style, $imgixOptions, $options);
        }

        $pictureClass = null;

        unset($imgixOptions['fm']);

        if (array_key_exists('pictureClass', $options)) {
            $pictureClass = $options['pictureClass'];
            unset($options['pictureClass']);
        }

        if (count($exclude) > 0) {
            if (in_array($asset->extension, $exclude)) {
                return [
                    'img' => [
                        'src' => $asset->url,
                    ],
                ];
            }
        }

        if (array_key_exists('sources', $style)) {
            $result['sources'] = $this->getSourcesArray($asset, $style['sources'], $imgixOptions, $options);
        }

        if (array_key_exists('img', $style)) {
            $result['img'] = $this->getImageArray($asset, $style['img'], $imgixOptions, $options);

            unset($options['imgix']);

            $result['img'] = array_merge($result['img'], $options);


            // Rename class to className for react
            if (array_key_exists('class', $result['img'])) {
                if (!empty($result['img']['class'])) {
                    $result['img']['className'] = $result['img']['class'];
                }
                unset($result['img']['class']);
            }

            if ($pictureClass) {
                $result['class'] = $pictureClass;
            }

            return $result;
        }

        unset($options['imgix']);

        if ($pictureClass) {
            $options['class'] = $pictureClass;
        }

        return array_merge($result, $options);
    }

    protected function normalizeAttributes($tag)
    {
        $tag = array_filter($tag, function ($attr) {
            if (is_array($attr)) {
                return false;
            }
            if (is_object($attr)) {
                return false;
            }

            return true;
        });

        $tag = array_map(function ($key, $value) {
            $key = strtolower($key);
            if ($key === 'classname') {
                return "class=\"{$value}\"";
            }
            return "{$key}=\"{$value}\"";
        }, array_keys($tag), array_values($tag));

        return implode(' ', $tag);
    }

    protected function getSize(Asset $asset, $style): array
    {
        $size = [];
        $width = $asset->width;
        $height = $asset->height;

        $aspectRatio = $style['aspectRatio'] ?? ($width &&  $height ? $width / $height : 0);

        if (isset($style['widths']) && is_array($style['widths']) && count($style['widths']) > 0) {
            $width = array_shift($style['widths']);
        }

        if (array_key_exists('width', $style)) {
            if ($style['width'] === true) {
                $size['width'] = $width;
            } else {
                $width = $style['width'];
            }
        }

        if (array_key_exists('height', $style)) {
            if ($style['height'] === true) {

                if ($aspectRatio !== 0) {
                    $size['height'] = intval($width / $aspectRatio);
                }
            }
        }

        return $size;
    }

    /*
     * @return mixed
     */
    public function getTag(Asset $asset = null, $key = 'default', array $options = [])
    {
        if (!$asset || !$this->canServeAsset($asset)) {
            return null;
        }

        $data = $this->getArray($asset, $key, $options);

        if (array_key_exists('sources', $data)) {
            $data['sources'] = array_map(function ($source) {
                return $this->normalizeAttributes($source);
            }, $data['sources']);
        }

        if (array_key_exists('img', $data)) {
            $data['img'] = $this->normalizeAttributes($data['img']);
        }

        $oldMode = Craft::$app->view->getTemplateMode();
        Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_SITE);

        $template = 'craft-imgix-picture/img';

        switch (true) {
            case $asset->kind === 'video':
                if (isset($data['video'])) {
                    $data['video'] = $this->normalizeAttributes($data['video']);
                }

                if (isset($data['download'])) {
                    $text = $data['download']['text'] ?? 'Download';

                    unset($data['download']['text']);

                    $data['download'] = [
                        'text' => $text,
                        'attributes' => $this->normalizeAttributes($data['download']),
                    ];
                }

                $template = 'craft-imgix-picture/video';
                break;
            case array_key_exists('sources', $data):
                $template = 'craft-imgix-picture/picture';
                break;
            default:
                $template = 'craft-imgix-picture/img';
                break;
        }


        $html =  Craft::$app->view->renderTemplate(
            $template,
            $data
        );

        Craft::$app->view->setTemplateMode($oldMode);
        return Template::raw($html);
    }

    public function getPreload(Asset $asset = null, $key = 'default', array $options = [])
    {
        if (!$asset || !$this->canServeAsset($asset)) {
            return null;
        }

        $data = $this->getArray($asset, $key, $options);

        $oldMode = Craft::$app->view->getTemplateMode();
        Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_SITE);

        $html =  Craft::$app->view->renderTemplate(
            'craft-imgix-picture/preload',
            $data
        );

        Craft::$app->view->setTemplateMode($oldMode);
        return Template::raw($html);
    }

    protected function getSrcSet(Asset $asset, $style, $imgixOptions = [])
    {
        if (count($style['widths']) < 1) {
            $style['widths'] = [$asset->width];
        }

        $srcSet = [];
        $aspectRatio = $style['aspectRatio'] ?? null;

        $transforms = [];

        foreach ($style['widths'] as $width) {
            $transform = [
                'width' => $width,
            ];

            if ($aspectRatio) {
                $transform['height'] = intval($width / $aspectRatio);
            }
            $transforms[] = $transform;
        }

        $image = $this->imgix->transformImage($asset, $transforms, $imgixOptions)->toArray();

        if (!$image) {
            return null;
        }

        if (!$image['transformed']) {
            return null;
        }

        usort($image['transformed'], function ($a, $b) {
            if ($a['width'] == $b['width']) {
                return 0;
            }
            return ($a['width'] < $b['width']) ? -1 : 1;
        });

        $srcSet = array_map(function ($item) {
            return "{$item['url']} {$item['width']}w";
        }, $image['transformed']);

        return $srcSet;
    }

    protected function getSourcesArray(Asset $asset, $sources, $imgixOptions = [], $options = [])
    {
        return array_map(function ($style) use ($asset, $imgixOptions, $options) {
            if (array_key_exists('imgix', $style)) {
                $imgixOptions = array_merge($imgixOptions, $style['imgix']);
                unset($style['imgix']);
            }

            if (array_key_exists('imgix', $options)) {
                $imgixOptions = array_merge($imgixOptions, $options['imgix']);
                unset($options['imgix']);
            }

            $srcSet = $this->getSrcSet($asset, $style, $imgixOptions);

            unset($style['aspectRatio']);
            unset($style['widths']);

            return array_merge($style, [
                'srcSet' => implode(', ', $srcSet),
            ]);
        }, $sources);
    }

    protected function getVideoSrc(Asset $asset, $style, $imgixOptions = [], $options = [])
    {
        return $this->imgix->transformVideo($asset, $style, $imgixOptions, $options)->toArray();
    }

    protected function getImageArray(Asset $asset, $style, $imgixOptions = [], $options = [])
    {
        $alt = $asset->alt ?? $asset->title ?? '';
        $alt = $style['alt'] ?? $alt;

        if (array_key_exists('imgix', $style)) {
            $imgixOptions = array_merge($imgixOptions, $style['imgix']);
            unset($style['imgix']);
        }

        if (array_key_exists('imgix', $options)) {
            $imgixOptions = array_merge($imgixOptions, $options['imgix']);
            unset($options['imgix']);
        }


        if (array_key_exists('alt', $options)) {
            $alt = $options['alt'];
        }

        $size = $this->getSize($asset, $style);

        $style = array_merge($style, $size);

        $srcSet = $this->getSrcSet($asset, $style, $imgixOptions);

        $src = array_shift($srcSet);

        $src = preg_replace('/(.*) (\d*w$)/', '$1', $src);

        unset($style['aspectRatio']);
        unset($style['widths']);

        if (count($srcSet)) {
            return array_merge($style, [
                'srcSet' => implode(', ', $srcSet),
                'src' => $src,
                'alt' => $alt,
            ]);
        }

        return array_merge($style, [
            'src' => $src,
            'alt' => $alt,
        ]);
    }

    protected function getVideoArray(Asset $asset, $style, $imgixOptions = [], $options = [])
    {
        $alt = $asset->alt ?? $asset->title ?? '';
        $alt = $style['alt'] ?? $alt;

        if (array_key_exists('imgix', $style)) {
            $imgixOptions = array_merge($imgixOptions, $style['imgix']);
            unset($style['imgix']);
        }

        if (array_key_exists('imgix', $options)) {
            $imgixOptions = array_merge($imgixOptions, $options['imgix']);
            unset($options['imgix']);
        }

        $video = $this->getVideoSrc($asset, $style, $imgixOptions, $options);

        if (!$video) {
            return null;
        }

        if (!$video['transformed']) {
            return null;
        }

        return $video['transformed'];
    }
}
