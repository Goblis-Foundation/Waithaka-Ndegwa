import {createTeamsRoom} from './room-controller.mjs';
createTeamsRoom(window,document,()=>import('./calling-adapter.mjs'));
