import { createRoot } from '@wordpress/element';
import SettingsApp from './SettingsApp';
import './settings.scss';

const el = document.getElementById( 'iib-settings-root' );
if ( el ) {
	createRoot( el ).render( <SettingsApp /> );
}
