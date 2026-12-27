import { withPhotos } from '../shared/orderScene';

/** The moving picture on an order: puts in photos of the goods. */
export default (photos) => ({
    paused: false,

    init() {
        this.$refs.picture.innerHTML = withPhotos(this.$refs.picture.innerHTML, photos);
    },

    toggle() {
        this.paused = !this.paused;
    },
});
