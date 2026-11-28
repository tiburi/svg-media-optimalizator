<?php
namespace SVGMO\Vendor\enshrined\svgSanitize\data;

defined( 'ABSPATH' ) || exit;

/**
 * Interface TagInterface
 *
 * @package SVGMO\Vendor\enshrined\svgSanitize\tags
 */
interface TagInterface
{

    /**
     * Returns an array of tags
     *
     * @return array
     */
    public static function getTags();

}