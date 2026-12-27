import { isPaused, setPaused, withPhotos } from '../shared/orderScene';

/** The moving picture on an order: puts in photos of the goods, and remembers a pause. */
export default (photos) => ({
    paused: isPaused(),

    init() {
        this.$refs.picture.innerHTML = withPhotos(this.$refs.picture.innerHTML, photos);
    },

    toggle() {
        this.paused = !this.paused;
        setPaused(this.paused);
    },
});
