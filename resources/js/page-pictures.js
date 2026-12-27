import { showErrorIos } from './ios-alert';
import { shrinkImage } from './shrink-image';

const MAX_SIDE = 2000;

/** Picks several pictures for a page title: shrinks and previews them before upload. */
export default ({ room }) => ({
    room,
    pictures: [],
    busy: false,

    async add(event) {
        const files = [...event.target.files];
        event.target.value = '';
        const left = this.room - this.pictures.length;
        if (files.length > left) {
            showErrorIos('Too many pictures', left > 0 ? `You can add ${left} more to this page.` : 'This page is full. Remove a picture first.');
        }
        this.busy = true;
        for (const file of files.slice(0, Math.max(0, left))) {
            const small = await shrinkImage(file, MAX_SIDE);
            this.pictures.push({ file: small, url: URL.createObjectURL(small) });
        }
        this.busy = false;
        this.sync();
    },

    drop(index) {
        const [picture] = this.pictures.splice(index, 1);
        URL.revokeObjectURL(picture.url);
        this.sync();
    },

    sync() {
        const transfer = new DataTransfer();
        this.pictures.forEach((p) => transfer.items.add(p.file));
        this.$refs.files.files = transfer.files;
    },
});
