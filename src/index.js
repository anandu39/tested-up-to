/**
 * Starts the admin screen.
 *
 * The PHP side prints an empty <div id="wtut-app"> and loads this script.
 * The stylesheet is imported here so the build writes it to
 * build/style-index.css, which the PHP side loads on this screen.
 */
import { createRoot } from '@wordpress/element';

import App from './App';
import './style.css';

const container = document.getElementById( 'wtut-app' );

if ( container ) {
	createRoot( container ).render( <App /> );
}
