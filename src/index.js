/**
 * WordPress dependencies
 */
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import App from './app';
import './style.css';

const root = document.getElementById( 'isudev-shop-stats' );

if ( root ) {
	createRoot( root ).render( <App /> );
}
