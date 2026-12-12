<?php

require_once __DIR__ . '/../../vendor/antecedent/patchwork/Patchwork.php';

class_alias( \lloc\MslsTests\WP_Widget::class, '\WP_Widget' );
class_alias( \lloc\MslsTests\WP_CLI::class, '\WP_CLI' );
class_alias( \lloc\MslsTests\WP_List_Table::class, '\WP_List_Table' );
class_alias( \lloc\MslsTests\WP_Query::class, '\WP_Query' );

require_once __DIR__ . '/../../includes/deprecated.php';
