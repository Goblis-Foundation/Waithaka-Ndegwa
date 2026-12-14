import React from 'react';
import {createRoot} from 'react-dom/client';
import {WebexMeetingsWidget} from '@webex/widgets';
import '@webex/widgets/dist/css/webex-widgets.css';
export function mountWidget(node,accessToken,meetingDestination){
 const root=createRoot(node);
 root.render(<WebexMeetingsWidget style={{width:'100%',height:'560px'}} accessToken={accessToken} meetingDestination={meetingDestination}/>);
 return ()=>root.unmount();
}
