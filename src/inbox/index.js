import { createRoot } from '@wordpress/element';
import App from './App';
import './inbox.scss';

const el = document.getElementById( 'iib-inbox-root' );
if ( el ) {
	createRoot( el ).render( <App /> );
}
