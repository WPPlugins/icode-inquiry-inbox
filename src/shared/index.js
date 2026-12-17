/**
 * Shared library of the admin apps, exposed as window.inquiryInbox for extensions such as
 * Inquiry Inbox Pro (script handle "inquiry-inbox-shared").
 */
import * as format from './format';
import * as vocab from './vocab';
import * as chips from './Chips';
import * as shell from './Shell';
import Icon, { Avatar, initials, avatarColors } from './icons';
import { api, errorMessage } from './api';
import { slot, slotElements, HOOK_PREFIX } from './slots';

window.inquiryInbox = {
	apiVersion: 1,
	api,
	errorMessage,
	format,
	vocab,
	...chips,
	...shell,
	Icon,
	Avatar,
	initials,
	avatarColors,
	slot,
	slotElements,
	HOOK_PREFIX,
};
