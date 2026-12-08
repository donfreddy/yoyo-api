/** Trix rich-text editor for CMS pages. Attachments are off: pages only hold formatted text and links. */
import 'trix';
import 'trix/dist/trix.css';
import '../css/rich-text.css';

document.addEventListener('trix-file-accept', (event) => event.preventDefault());
