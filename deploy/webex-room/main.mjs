import {createWebexRoom} from './room-controller.mjs';
createWebexRoom(window,document,()=>import('./widget.jsx'));
