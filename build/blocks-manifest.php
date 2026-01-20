<?php
// This file is generated. Do not modify it manually.
return array(
	'ts-gfm-block' => array(
		'$schema'      => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'   => 3,
		'name'         => 'tarosky/gfm',
		'version'      => '1.0.0',
		'title'        => 'GitHub Flavored Markdown',
		'category'     => 'text',
		'icon'         => 'editor-code',
		'description'  => 'GitHub Flavored Markdown (GFM) ブロック',
		'attributes'   => array(
			'markdown' => array(
				'type'    => 'string',
				'default' => '',
			),
		),
		'example'      => array(),
		'supports'     => array(
			'html' => false,
		),
		'textdomain'   => 'ts-gfm',
		'editorScript' => 'file:./index.js',
		'editorStyle'  => 'file:./index.css',
		'style'        => 'file:./style-index.css',
		'viewScript'   => array(
			'file:./view.js',
		),
		'viewStyle'    => array(
			'prism-theme',
		),
	),
);
